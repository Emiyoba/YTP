<?php

namespace App\Modules\Mentorship\Services;

use App\Modules\Mentorship\Models\MentorshipMaterial as Material;
use App\Modules\Mentorship\Models\MentorshipMaterialVersion as Version;
use App\Modules\Mentorship\Models\MentorshipProgramme as Programme;
use App\Modules\Mentorship\Models\MentorshipProgrammeContribution as Contribution;
use App\Modules\Mentorship\Models\MentorshipProgrammeSupporter as Supporter;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Supporting organisations (M7.7b, P13, D-179). A manager invites a verified organisation that supports
 * mentorship; its `mentorship.admin` accepts with a short statement and an optional number of sponsored places,
 * shown on the programme's public page. Either side can end it. A supporter's administrators and content
 * managers may offer links (never files) to programmes it supports; a content manager of the programme's
 * organisation accepts one, which becomes an organisation material naming the supporter, or declines it with
 * a message. The supporter sees its own statement, the programme's public page and the status of its own
 * contributions, never participants (§4.3, founding principles §6).
 */
class ProgrammeSupporters
{
    public function __construct(
        private readonly Programmes $programmes,
        private readonly OrganisationMentorship $organisations,
    ) {}

    /* The programme's side ------------------------------------------------------------------------------ */

    /** @return Collection<int, Supporter> invited and active supporters, then ended and declined ones */
    public function forProgramme(Programme $programme): Collection
    {
        return Supporter::with('organisation:id,name')->where('programme_id', $programme->id)
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'invited' THEN 1 ELSE 2 END")->orderByDesc('invited_at')->limit(50)->get();
    }

    /**
     * Organisations a manager may invite: verified, not suspended, supporting mentorship, not the programme's
     * own and not already invited or supporting it. Searched by name.
     *
     * @return Collection<int, Organisation>
     */
    public function candidates(Programme $programme, ?string $q): Collection
    {
        $open = Supporter::where('programme_id', $programme->id)->whereIn('status', Supporter::OPEN)->select('organisation_id');
        $query = Organisation::where('mentorship_mode', 'supports')->where('id', '<>', $programme->organisation_id)->whereNotIn('id', $open);
        if ($q !== null && trim($q) !== '') {
            $query->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower(trim($q)), '%_\\').'%']);
        }

        return $query->orderBy('name')->limit(60)->get()->filter(fn (Organisation $o) => $o->isVerified() && ! $o->isSuspended())->take(20)->values();
    }

    public function invite(OrganisationMember $actor, string $programmeId, string $organisationId): Supporter
    {
        try {
            $row = DB::transaction(function () use ($actor, $programmeId, $organisationId) {
                $programme = $this->programmes->managed($actor, $programmeId);
                if (! in_array($programme->status, [Programme::DRAFT, Programme::PUBLISHED, Programme::OPEN, Programme::CLOSED, Programme::ACTIVE], true)) {
                    throw ValidationException::withMessages(['organisation_id' => 'Supporters can be invited while the programme is running and not suspended.']);
                }
                if (! $this->candidateById($programme, $organisationId)) {
                    throw ValidationException::withMessages(['organisation_id' => 'Choose a verified organisation that supports mentorship and is not already invited.']);
                }
                if (Supporter::where('programme_id', $programme->id)->whereIn('status', Supporter::OPEN)->count() >= Supporter::MAX_PER_PROGRAMME) {
                    throw ValidationException::withMessages(['organisation_id' => 'A programme can have at most '.Supporter::MAX_PER_PROGRAMME.' supporters.']);
                }
                $row = Supporter::create(['programme_id' => $programme->id, 'organisation_id' => $organisationId, 'status' => Supporter::INVITED,
                    'invited_by' => $actor->user_id, 'invited_at' => now()]);
                $this->programmes->event($programme, 'supporter', $row->id, null, Supporter::INVITED, 'supporter_invited', $actor->user);

                return $row;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'mentorship_programme_supporters_one_open')) {
                throw ValidationException::withMessages(['organisation_id' => 'This organisation is already invited.']);
            }
            throw $e;
        }
        $row->load(['programme.organisation', 'organisation']);
        foreach (OrganisationMember::with('user')->where('organisation_id', $organisationId)
            ->whereIn('id', Key::where('permission', Key::ADMIN)->select('organisation_member_id'))->get() as $admin) {
            $admin->user?->notify(new OpportunityNotice('programme_supporter_invited', 'employer', "{$row->programme->organisation->name} invites you to support a programme", [
                "{$row->programme->organisation->name} invites {$row->organisation->name} to support its mentorship programme \"{$row->programme->title}\". "
                .'A mentorship administrator can accept or decline the invitation on your organisation\'s mentorship page.',
            ], "/app/employer/organisations/{$organisationId}/mentorship"));
        }

        return $row;
    }

    private function candidateById(Programme $programme, string $organisationId): bool
    {
        $o = Organisation::find($organisationId);

        return $o !== null && $o->id !== $programme->organisation_id && $o->mentorship_mode === 'supports' && $o->isVerified() && ! $o->isSuspended()
            && ! Supporter::where('programme_id', $programme->id)->where('organisation_id', $o->id)->whereIn('status', Supporter::OPEN)->exists();
    }

    /** A manager withdraws an invitation or ends a support. */
    public function endByProgramme(OrganisationMember $actor, string $programmeId, string $supporterId): void
    {
        DB::transaction(function () use ($actor, $programmeId, $supporterId) {
            $programme = $this->programmes->managed($actor, $programmeId);
            $row = Supporter::whereKey($supporterId)->where('programme_id', $programme->id)->whereIn('status', Supporter::OPEN)->lockForUpdate()->first();
            abort_if($row === null, 404);
            $this->end($programme, $row, $actor, 'programme');
        });
    }

    /* The supporter's side ------------------------------------------------------------------------------ */

    /** @return Collection<int, Supporter> the programmes this organisation is invited to or supports */
    public function forSupporter(OrganisationMember $member): Collection
    {
        abort_unless($this->organisations->has($member, Key::ADMIN) || $this->organisations->has($member, Key::CONTENT_MANAGER), 403,
            'You need the "Mentorship administrator" or "Content manager" mentorship permission in this organisation.');

        return Supporter::with(['programme.organisation:id,name', 'programme.topics'])->where('organisation_id', $member->organisation_id)
            ->orderByRaw("CASE status WHEN 'invited' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")->orderByDesc('invited_at')->limit(100)->get();
    }

    /** The supporter's administrator accepts (with a statement and sponsored places) or declines. */
    public function answer(OrganisationMember $actor, string $supporterId, bool $accept, ?string $statement, ?int $places): Supporter
    {
        $this->organisations->require($actor, Key::ADMIN);

        return DB::transaction(function () use ($actor, $supporterId, $accept, $statement, $places) {
            $row = Supporter::whereKey($supporterId)->where('organisation_id', $actor->organisation_id)->where('status', Supporter::INVITED)->lockForUpdate()->first();
            abort_if($row === null, 404);
            $programme = Programme::findOrFail($row->programme_id);
            if ($accept) {
                if (! in_array($programme->status, [Programme::DRAFT, Programme::PUBLISHED, Programme::OPEN, Programme::CLOSED, Programme::ACTIVE], true)) {
                    throw ValidationException::withMessages(['supporter' => 'This programme is not running now, so the invitation cannot be accepted.']);
                }
                if ($reason = $this->organisations->blockedReason(Organisation::findOrFail($actor->organisation_id))) {
                    throw ValidationException::withMessages(['supporter' => $reason]);
                }
                if ($statement === null || mb_strlen(trim($statement)) < 10) {
                    throw ValidationException::withMessages(['statement' => 'Write a short statement (at least 10 characters) for the programme page.']);
                }
            }
            $to = $accept ? Supporter::ACTIVE : Supporter::DECLINED;
            $row->forceFill(['status' => $to, 'responded_by' => $actor->user_id, 'responded_at' => now(),
                'statement' => $accept ? trim((string) $statement) : null, 'sponsored_places' => $accept ? $places : null])->save();
            $this->programmes->event($programme, 'supporter', $row->id, Supporter::INVITED, $to, $accept ? 'supporter_accepted' : 'supporter_declined', $actor->user);
            app(ProgrammeNotices::class)->supporterAnswered($row->load(['programme', 'organisation']), $accept);

            return $row;
        });
    }

    /** The supporter's administrator ends its support. */
    public function endBySupporter(OrganisationMember $actor, string $supporterId): void
    {
        $this->organisations->require($actor, Key::ADMIN);
        DB::transaction(function () use ($actor, $supporterId) {
            $row = Supporter::whereKey($supporterId)->where('organisation_id', $actor->organisation_id)->where('status', Supporter::ACTIVE)->lockForUpdate()->first();
            abort_if($row === null, 404);
            $this->end(Programme::findOrFail($row->programme_id), $row, $actor, 'supporter');
        });
    }

    /* Contributions (links only) ------------------------------------------------------------------------ */

    /** @return Collection<int, Contribution> the supporter's own contributions to one programme */
    public function contributionsOf(string $organisationId, string $programmeId): Collection
    {
        return Contribution::where('organisation_id', $organisationId)->where('programme_id', $programmeId)->orderByDesc('created_at')->limit(100)->get();
    }

    /** @param array{title: string, description?: ?string, url: string, usage: string, licence?: ?string} $data */
    public function contribute(OrganisationMember $actor, string $supporterId, array $data): Contribution
    {
        abort_unless($this->organisations->has($actor, Key::ADMIN) || $this->organisations->has($actor, Key::CONTENT_MANAGER), 403,
            'You need the "Mentorship administrator" or "Content manager" mentorship permission in this organisation.');
        $url = MentorshipFiles::checkedLink($data['url'], 'url');

        return DB::transaction(function () use ($actor, $supporterId, $data, $url) {
            $row = Supporter::whereKey($supporterId)->where('organisation_id', $actor->organisation_id)->where('status', Supporter::ACTIVE)->lockForUpdate()->first();
            abort_if($row === null, 404);
            $programme = Programme::findOrFail($row->programme_id);
            if (! $programme->isRunning() || $programme->status === Programme::SUSPENDED) {
                throw ValidationException::withMessages(['url' => 'This programme is not taking contributions now.']);
            }
            if (Contribution::where('programme_id', $programme->id)->where('organisation_id', $actor->organisation_id)->where('status', Contribution::SUBMITTED)->count() >= Contribution::MAX_WAITING) {
                throw ValidationException::withMessages(['url' => 'You have '.Contribution::MAX_WAITING.' contributions waiting for review. Wait for answers first.']);
            }
            $contribution = Contribution::create([
                'programme_id' => $programme->id, 'organisation_id' => $actor->organisation_id, 'submitted_by' => $actor->user_id,
                'title' => trim($data['title']), 'description' => ($data['description'] ?? null) ?: null, 'url' => $url, 'usage' => $data['usage'],
                'licence' => $data['usage'] === 'open_licence' ? trim((string) ($data['licence'] ?? '')) : null, 'status' => Contribution::SUBMITTED,
            ]);
            $this->programmes->event($programme, 'contribution', $contribution->id, null, Contribution::SUBMITTED, 'contribution_submitted', $actor->user);
            app(ProgrammeNotices::class)->contributionOffered($contribution->load(['programme', 'organisation']));

            return $contribution;
        });
    }

    /** @return Collection<int, Contribution> contributions waiting for this organisation's content managers, then recent answers */
    public function forReview(OrganisationMember $member): Collection
    {
        $this->organisations->require($member, Key::CONTENT_MANAGER);

        return Contribution::with(['programme:id,title,organisation_id', 'organisation:id,name'])
            ->whereIn('programme_id', Programme::where('organisation_id', $member->organisation_id)->select('id'))
            ->orderByRaw("CASE status WHEN 'submitted' THEN 0 ELSE 1 END")->orderByDesc('created_at')->limit(100)->get();
    }

    /** A content manager accepts (the link becomes an organisation material naming the supporter) or declines. */
    public function review(OrganisationMember $actor, string $contributionId, bool $accept, ?string $message): Contribution
    {
        $this->organisations->require($actor, Key::CONTENT_MANAGER);

        return DB::transaction(function () use ($actor, $contributionId, $accept, $message) {
            $contribution = Contribution::whereKey($contributionId)
                ->whereIn('programme_id', Programme::where('organisation_id', $actor->organisation_id)->select('id'))->lockForUpdate()->first();
            abort_if($contribution === null, 404);
            if ($contribution->status !== Contribution::SUBMITTED) {
                throw ValidationException::withMessages(['contribution' => 'This contribution has already been answered.']);
            }
            $materialId = null;
            if ($accept) {
                if (Material::where('owner_organisation_id', $actor->organisation_id)->count() >= Material::MAX_PER_OWNER) {
                    throw ValidationException::withMessages(['contribution' => 'Your library is full. Delete or archive some items first.']);
                }
                $material = Material::create([
                    'owner_organisation_id' => $actor->organisation_id, 'created_by' => $actor->user_id, 'kind' => Material::LINK,
                    'title' => $contribution->title, 'description' => $contribution->description, 'usage' => $contribution->usage,
                    'licence' => $contribution->licence, 'status' => Material::ACTIVE, 'version' => 1,
                    'contributed_by_organisation_id' => $contribution->organisation_id,
                ]);
                Version::create(['material_id' => $material->id, 'version' => 1, 'url' => $contribution->url, 'actor_id' => $actor->user_id]);
                $materialId = $material->id;
            }
            $to = $accept ? Contribution::ACCEPTED : Contribution::DECLINED;
            $contribution->forceFill(['status' => $to, 'reviewed_by' => $actor->user_id, 'reviewed_at' => now(), 'review_message' => $message ?: null,
                'material_id' => $materialId])->save();
            $this->programmes->event(Programme::findOrFail($contribution->programme_id), 'contribution', $contribution->id, Contribution::SUBMITTED, $to,
                $accept ? 'contribution_accepted' : 'contribution_declined', $actor->user);

            return $contribution;
        });
    }

    private function end(Programme $programme, Supporter $row, OrganisationMember $actor, string $side): void
    {
        $from = $row->status;
        $row->forceFill(['status' => Supporter::ENDED, 'ended_by' => $actor->user_id, 'ended_at' => now(), 'ended_side' => $side])->save();
        $this->programmes->event($programme, 'supporter', $row->id, $from, Supporter::ENDED, 'supporter_ended', $actor->user);
    }
}
