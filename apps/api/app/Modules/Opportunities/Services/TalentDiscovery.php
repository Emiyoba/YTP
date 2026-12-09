<?php

namespace App\Modules\Opportunities\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Cvs\Services\CvSnapshotBuilder;
use App\Modules\Entitlements\Services\Entitlements;
use App\Modules\Opportunities\Models\OpportunityReport;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\TalentInvitation;
use App\Modules\Opportunities\Models\TalentProfileView;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\PrivacyService;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Employer talent discovery (M3.7, M3_PLAN §M3.7): consented profiles only.
 *  - who can search: members of a verified organisation that is not suspended;
 *  - who can be found: PrivacyService::findable() (discoverable, current consent version), checked
 *    on every search, opening and invitation, so withdrawal takes effect at once;
 *  - what is shown: the same filtered content as other third parties, labelled self-declared;
 *    never email, CVs, documents, referees or consent records;
 *  - each opening is recorded and shown to the young person (organisation name and date only);
 *  - contact goes through the young person: an invitation to apply to a published posting.
 */
class TalentDiscovery
{
    public const PER_PAGE = 20;

    /** Sections shown to employers: as for applications, never referees. */
    public const SECTIONS = Applications::SECTIONS;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Organisations $organisations,
        private readonly CvSnapshotBuilder $sections,
        private readonly Moderation $moderation,
        private readonly OpportunityNotifier $notifier,
        private readonly Entitlements $entitlements,
    ) {}

    /** The caller's membership of an organisation that may use talent search: 404 for non-members, 403 otherwise. */
    public function member(User $user, string $organisationId): OrganisationMember
    {
        $member = $this->organisations->membership($user, $organisationId);
        $organisation = $member->organisation;
        abort_if($organisation->isSuspended(), 403, 'This organisation is suspended, so it cannot search for talent.');
        abort_unless($organisation->isVerified(), 403, 'Only verified organisations can search for talent.');

        return $member;
    }

    /**
     * @param  array{q?: ?string, skill_id?: ?string, province_id?: ?string, availability?: ?string, education_level?: ?string, page?: ?int}  $filters
     * @return LengthAwarePaginator<int, TalentProfile>
     */
    public function search(User $user, string $organisationId, array $filters): LengthAwarePaginator
    {
        $this->member($user, $organisationId);
        $key = isset($filters['q']) ? TermKey::of((string) $filters['q']) : '';

        return PrivacyService::findable()->with(['user', 'province'])
            ->where('talent_profiles.user_id', '<>', $user->id)
            ->when($filters['province_id'] ?? null, fn (Builder $q, $v) => $q->where('talent_profiles.province_id', $v))
            ->when($filters['availability'] ?? null, fn (Builder $q, $v) => $q->where('talent_profiles.availability', $v))
            ->when($filters['education_level'] ?? null, fn (Builder $q, $v) => $q->whereExists(fn ($e) => $e->selectRaw('1')
                ->from('talent_education')->whereColumn('talent_education.user_id', 'talent_profiles.user_id')->where('talent_education.level', $v)))
            ->when($filters['skill_id'] ?? null, fn (Builder $q, $v) => $q->whereExists(fn ($s) => $s->selectRaw('1')
                ->from('talent_skills')->whereColumn('talent_skills.user_id', 'talent_profiles.user_id')->where('talent_skills.skill_id', $v)))
            ->when($key !== '', fn (Builder $q) => $this->matchSkillWording($q, $key))
            ->orderByDesc('talent_profiles.updated_at')->orderBy('talent_profiles.id')
            ->paginate(self::PER_PAGE, ['talent_profiles.*'], 'page', (int) ($filters['page'] ?? 1));
    }

    /** One search result: no contact details, top skills through the moderation filter. @return array<string, mixed> */
    public function card(TalentProfile $profile): array
    {
        return [
            'id' => $profile->id,
            'name' => $profile->user?->full_name,
            'category' => $profile->category,
            'headline' => $profile->headline,
            'province' => $profile->province?->name,
            'town' => $profile->town,
            'availability' => $profile->availability,
            'top_skills' => collect($this->sections->sectionItems($profile->user, 'skills'))->take(5)->pluck('name')->values()->all(),
            'self_declared' => true,
        ];
    }

    /**
     * Opens a findable profile (404 otherwise) and records the opening for the young person.
     *
     * @return array<string, mixed>
     */
    public function open(User $viewer, string $organisationId, string $profileId): array
    {
        $member = $this->member($viewer, $organisationId);
        $profile = $this->findable($profileId);
        abort_if($profile->user_id === $viewer->id, 404);

        TalentProfileView::create(['organisation_id' => $organisationId, 'subject_user_id' => $profile->user_id, 'viewer_id' => $viewer->id]);

        $profile->load(['user', 'province', 'careerInterests', 'industries']);

        return [
            'profile' => [
                'id' => $profile->id,
                'name' => $profile->user->full_name,
                'self_declared' => true,
                'category' => $profile->category,
                'headline' => $profile->headline,
                'bio' => $profile->bio,
                'province' => $profile->province?->name,
                'town' => $profile->town,
                'availability' => $profile->availability,
                'availability_note' => $profile->availability_note,
                'open_to' => $profile->open_to,
                'career_interests' => $profile->careerInterests->pluck('title')->values()->all(),
                'industries' => $profile->industries->pluck('name')->values()->all(),
            ],
            'sections' => collect(self::SECTIONS)->mapWithKeys(fn (string $key) => [$key => $this->sections->sectionItems($profile->user, $key)->all()])->all(),
            'invitations' => TalentInvitation::with('posting:id,title')->where('organisation_id', $organisationId)->where('user_id', $profile->user_id)
                ->orderByDesc('created_at')->orderByDesc('id')->get()->map(fn (TalentInvitation $i) => [
                    'id' => $i->id, 'posting_id' => $i->posting_id, 'posting_title' => $i->posting?->title,
                    'status' => $i->status, 'created_at' => $i->created_at->toIso8601ZuluString(),
                ])->all(),
            'postings' => $this->invitablePostings($member)->map(fn (Posting $p) => ['id' => $p->id, 'title' => $p->title, 'type' => $p->type])->all(),
            'invitations_left_today' => $this->invitationsLeft($organisationId),
            'invitation_allowance' => $this->invitationAllowance($organisationId),
        ];
    }

    /** Postings the member can invite people to: open, published and visible; recruiters only their own. @return Collection<int, Posting> */
    public function invitablePostings(OrganisationMember $member): Collection
    {
        return Posting::where('organisation_id', $member->organisation_id)->where('status', Posting::PUBLISHED)
            ->where('moderation_status', Posting::VISIBLE)->where('closes_at', '>', now())
            ->when(! $member->isOwner(), fn ($q) => $q->where('created_by', $member->user_id))
            ->orderBy('title')->get(['id', 'title', 'type', 'organisation_id', 'created_by']);
    }

    /** M5a pilot (D-139): the limit comes from the entitlements service; the invitations are counted here. */
    public function invitationsLeft(string $organisationId): int
    {
        $sent = TalentInvitation::where('organisation_id', $organisationId)
            ->where('created_at', '>', $this->entitlements->windowStart(TalentInvitation::FEATURE))->count();

        return $this->entitlements->remaining(Organisation::findOrFail($organisationId), TalentInvitation::FEATURE, $sent);
    }

    /** The limit, why it is what it is, and where to ask for more (M5a §1, §1.1). @return array<string, mixed> */
    public function invitationAllowance(string $organisationId): array
    {
        return $this->entitlements->explain(Organisation::findOrFail($organisationId), TalentInvitation::FEATURE) + [
            'left' => $this->invitationsLeft($organisationId),
            'allowances_path' => "/app/employer/organisations/{$organisationId}/allowances",
        ];
    }

    /** "Your organisation has sent 20 …", naming a higher limit that ended in the last 30 days (M5a §1). */
    public function limitReachedMessage(Organisation $organisation): string
    {
        $why = $this->entitlements->explain($organisation, TalentInvitation::FEATURE);
        $ended = $why['ended_recently'];
        if ($ended !== null) {
            $date = Carbon::parse($ended['ended_at'])->subSecond()->setTimezone('Africa/Lusaka')->format('j F Y');
            $what = $ended['source'] === 'sponsored' ? 'Your partner allowance' : 'Your higher limit';

            return "{$what} ended on {$date}; your organisation is back to {$why['value']} invitations in any 24 hours and has sent them all. Try again later, or ask YTP for a higher limit.";
        }

        return "Your organisation has sent {$why['value']} invitations in the last 24 hours. Try again later, or ask YTP for a higher limit.";
    }

    public function invite(User $inviter, string $organisationId, string $profileId, string $postingId, ?string $message): TalentInvitation
    {
        $member = $this->member($inviter, $organisationId);
        $profile = $this->findable($profileId);
        abort_if($profile->user_id === $inviter->id, 404);
        if (! $this->invitablePostings($member)->contains('id', $postingId)) {
            throw ValidationException::withMessages(['posting_id' => 'Choose one of your organisation\'s open, published opportunities.']);
        }

        try {
            return DB::transaction(function () use ($inviter, $organisationId, $profile, $postingId, $message) {
                // The organisation row serialises simultaneous invitations for the limit.
                Organisation::whereKey($organisationId)->lockForUpdate()->firstOrFail();
                if ($this->invitationsLeft($organisationId) === 0) {
                    throw new InvitationLimitReached;
                }
                if (TalentInvitation::where('posting_id', $postingId)->where('user_id', $profile->user_id)->exists()) {
                    throw ValidationException::withMessages(['posting_id' => 'This person has already been invited to this opportunity.']);
                }
                $invitation = TalentInvitation::create([
                    'organisation_id' => $organisationId, 'posting_id' => $postingId, 'user_id' => $profile->user_id,
                    'invited_by' => $inviter->id, 'message' => $message ?: null, 'status' => TalentInvitation::SENT,
                ]);
                $this->audit->record('talent.invited', $inviter, $invitation, metadata: [
                    'invitation_id' => $invitation->id, 'organisation_id' => $organisationId, 'posting_id' => $postingId,
                ]);
                $this->notifier->invitationSent($invitation);

                return $invitation;
            });
        } catch (InvitationLimitReached) {
            // Recorded after the rollback, for the usage report (M5a §1.3).
            $organisation = Organisation::findOrFail($organisationId);
            $this->entitlements->refused($organisation, TalentInvitation::FEATURE, $this->entitlements->limit($organisation, TalentInvitation::FEATURE));
            throw ValidationException::withMessages(['posting_id' => $this->limitReachedMessage($organisation)]);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'talent_invitations_posting_id_user_id_unique')) {
                throw ValidationException::withMessages(['posting_id' => 'This person has already been invited to this opportunity.']);
            }
            throw $e;
        }
    }

    /** The young person's invitations, newest first. @return Collection<int, TalentInvitation> */
    public function invitationsFor(User $user): Collection
    {
        return TalentInvitation::with(['organisation:id,name', 'posting'])->where('user_id', $user->id)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get();
    }

    public function invitationFor(User $user, string $invitationId): TalentInvitation
    {
        $invitation = TalentInvitation::with(['organisation', 'posting'])->where('user_id', $user->id)->whereKey($invitationId)->first();
        abort_if($invitation === null, 404);

        return $invitation;
    }

    public function decline(User $user, string $invitationId): TalentInvitation
    {
        return DB::transaction(function () use ($user, $invitationId) {
            $invitation = TalentInvitation::where('user_id', $user->id)->whereKey($invitationId)->lockForUpdate()->first();
            abort_if($invitation === null, 404);
            if ($invitation->status !== TalentInvitation::SENT) {
                throw ValidationException::withMessages(['invitation' => 'You have already answered this invitation.']);
            }
            $invitation->forceFill(['status' => TalentInvitation::DECLINED, 'responded_at' => now()])->save();
            $this->audit->record('talent.invitation_declined', $user, $invitation, metadata: ['invitation_id' => $invitation->id]);

            return $invitation;
        });
    }

    /** A reported invitation is a report about the organisation that carries the invitation (M3.6 queue). */
    public function report(User $user, string $invitationId, string $reason, ?string $details): OpportunityReport
    {
        $invitation = $this->invitationFor($user, $invitationId);

        return $this->moderation->report($user, null, $invitation->organisation, $reason, $details, $invitation->id);
    }

    /** Applying to a posting answers the person's invitation to it (inside the application's transaction). */
    public static function markApplied(User $applicant, string $postingId): void
    {
        $invitation = TalentInvitation::where('posting_id', $postingId)->where('user_id', $applicant->id)
            ->where('status', TalentInvitation::SENT)->lockForUpdate()->first();
        if ($invitation !== null) {
            $invitation->forceFill(['status' => TalentInvitation::APPLIED, 'responded_at' => now()])->save();
        }
    }

    /** Organisations that opened the young person's profile: name and date only, never the member. @return LengthAwarePaginator<int, TalentProfileView> */
    public function viewsFor(User $user, int $page = 1): LengthAwarePaginator
    {
        return TalentProfileView::with('organisation:id,name')->where('subject_user_id', $user->id)
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(25, ['*'], 'page', $page);
    }

    private function findable(string $profileId): TalentProfile
    {
        $profile = PrivacyService::findable()->with('user')->whereKey($profileId)->first();
        abort_if($profile === null, 404);

        return $profile;
    }

    /**
     * Free text matches catalogue skill names and aliases, and custom skill wording that is not
     * restricted by moderation (fail closed: a restricted word never matches, even with an exception,
     * so a search cannot reveal hidden wording).
     *
     * @param  Builder<TalentProfile>  $query
     */
    private function matchSkillWording(Builder $query, string $key): void
    {
        $like = '%'.addcslashes($key, '\\%_').'%';

        $query->whereExists(fn ($s) => $s->selectRaw('1')->from('talent_skills as ts')
            ->whereColumn('ts.user_id', 'talent_profiles.user_id')
            ->where(fn ($w) => $w
                ->whereExists(fn ($c) => $c->selectRaw('1')->from('skills')->whereColumn('skills.id', 'ts.skill_id')
                    ->where(fn ($n) => $n->where('skills.name_key', 'like', $like)
                        ->orWhereExists(fn ($a) => $a->selectRaw('1')->from('skill_aliases')
                            ->whereColumn('skill_aliases.skill_id', 'skills.id')->where('skill_aliases.alias_key', 'like', $like))))
                ->orWhere(fn ($c) => $c->whereNull('ts.skill_id')->where('ts.custom_key', 'like', $like)
                    ->whereNotExists(fn ($r) => $r->selectRaw('1')->from('content_restrictions')
                        ->where('content_restrictions.kind', 'skill')->where('content_restrictions.status', 'active')
                        ->whereColumn('content_restrictions.term_key', 'ts.custom_key')))));
    }
}
