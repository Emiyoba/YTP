<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipProgramme as Programme;
use App\Modules\Mentorship\Models\MentorshipProgrammeApplication as Application;
use App\Modules\Mentorship\Models\MentorshipProgrammeEvent;
use App\Modules\Mentorship\Models\MentorshipProgrammeManager as Manager;
use App\Modules\Mentorship\Models\MentorshipProgrammeMember as Member;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor as ProgrammeMentor;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Mentorship\Models\OrganisationMentorshipProfile;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mentorship programmes, the organisation's side (M7.7a, M7_7_PLAN §4.2, D-179).
 *  - P2: a `mentorship.programme_manager` holder creates a programme and manages it with the managers they
 *    add; a manager controls only the programmes they manage (others are 404 to them). `mentorship.admin`
 *    holders see every programme and add or remove managers; coordinators see programmes to match people.
 *  - The lifecycle (M7.1 §6) moves by the managers' actions and by the daily round on the dates
 *    (Africa/Lusaka): applications open and close, the programme starts and completes (P8).
 *  - P6: managers invite affiliated mentors; each accepts or declines; P9 when one leaves.
 * Every move writes an event and an audit entry with ids only.
 */
class Programmes
{
    public const ZONE = 'Africa/Lusaka';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly OrganisationMentorship $organisations,
        private readonly ProgrammeNotices $notices,
    ) {}

    /* Access ----------------------------------------------------------------------------------- */

    public function member(User $user, string $organisationId): OrganisationMember
    {
        return $this->organisations->member($user, $organisationId);
    }

    public function manages(OrganisationMember $member, Programme $programme): bool
    {
        return $programme->organisation_id === $member->organisation_id && $this->organisations->has($member, Key::PROGRAMME_MANAGER)
            && Manager::where('programme_id', $programme->id)->where('organisation_member_id', $member->id)->exists();
    }

    /** Admins see every programme; coordinators see them to match participants; managers see their own. */
    public function sees(OrganisationMember $member, Programme $programme): bool
    {
        return $programme->organisation_id === $member->organisation_id
            && ($this->organisations->has($member, Key::ADMIN) || $this->organisations->has($member, Key::COORDINATOR) || $this->manages($member, $programme));
    }

    /** A programme the member may see, or 404. */
    public function find(OrganisationMember $member, string $programmeId, bool $lock = false): Programme
    {
        $programme = Programme::whereKey($programmeId)->where('organisation_id', $member->organisation_id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_if($programme === null || ! $this->sees($member, $programme), 404);

        return $programme;
    }

    /** A programme the member manages: 404 if they cannot see it, 403 if they see it without managing it. */
    public function managed(OrganisationMember $member, string $programmeId, bool $lock = true): Programme
    {
        $programme = $this->find($member, $programmeId, $lock);
        abort_unless($this->manages($member, $programme), 403, 'Only this programme\'s managers can do this.');

        return $programme;
    }

    /** @return Collection<int, Programme> */
    public function forMember(OrganisationMember $member): Collection
    {
        $all = $this->organisations->has($member, Key::ADMIN) || $this->organisations->has($member, Key::COORDINATOR);
        abort_unless($all || $this->organisations->has($member, Key::PROGRAMME_MANAGER), 403, 'You need the "Programme manager" mentorship permission in this organisation.');

        return Programme::with('topics')->where('organisation_id', $member->organisation_id)
            ->when(! $all, fn ($q) => $q->whereIn('id', Manager::where('organisation_member_id', $member->id)->select('programme_id')))
            ->orderByRaw("CASE WHEN status IN ('completed', 'archived') THEN 1 ELSE 0 END")->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();
    }

    public static function today(): string
    {
        return now(self::ZONE)->toDateString();
    }

    /** Taken places: accepted applications waiting for confirmation, and participants still taking part. */
    public function placesTaken(Programme $programme): int
    {
        return Application::where('programme_id', $programme->id)->where('status', Application::ACCEPTED)->count()
            + Member::where('programme_id', $programme->id)->whereIn('status', Member::OPEN)->count();
    }

    /** Listed and its organisation visible (J2, J3): what mentees may find and apply to. */
    public function listedToMentees(Programme $programme): bool
    {
        $organisation = $programme->organisation;

        return in_array($programme->status, Programme::LISTED, true) && $programme->moderation_hidden_at === null && $organisation !== null && $organisation->mentorship_mode === 'offers'
            && $this->organisations->visible($organisation, OrganisationMentorshipProfile::where('organisation_id', $organisation->id)->first());
    }

    /* Creating and changing ---------------------------------------------------------------------- */

    /** @param array<string, mixed> $data validated */
    public function create(OrganisationMember $actor, array $data): Programme
    {
        $this->organisations->require($actor, Key::PROGRAMME_MANAGER);

        return DB::transaction(function () use ($actor, $data) {
            $organisation = Organisation::whereKey($actor->organisation_id)->lockForUpdate()->firstOrFail();
            if ($organisation->mentorship_mode !== 'offers') {
                throw ValidationException::withMessages(['programme' => 'Only an organisation that offers mentorship can run programmes.']);
            }
            if (Programme::where('organisation_id', $organisation->id)->where('status', '<>', Programme::ARCHIVED)->count() >= Programme::MAX_PER_ORGANISATION) {
                throw ValidationException::withMessages(['programme' => 'Your organisation has '.Programme::MAX_PER_ORGANISATION.' programmes. Archive a completed one, or delete a draft, first.']);
            }
            $this->checkDates($data);
            $programme = Programme::create(array_intersect_key($data, array_flip((new Programme)->getFillable())) + [
                'organisation_id' => $organisation->id, 'status' => Programme::DRAFT, 'created_by' => $actor->user_id,
            ]);
            $this->syncTopics($programme, $data['topics']);
            Manager::create(['programme_id' => $programme->id, 'organisation_member_id' => $actor->id, 'added_by' => $actor->user_id, 'added_at' => now()]);
            $this->event($programme, 'programme', $programme->id, null, Programme::DRAFT, 'created', $actor->user);

            return $programme;
        });
    }

    /** @param array<string, mixed> $data validated */
    public function update(OrganisationMember $actor, string $programmeId, array $data): Programme
    {
        return DB::transaction(function () use ($actor, $programmeId, $data) {
            $programme = $this->managed($actor, $programmeId);
            if (! $programme->isRunning()) {
                throw ValidationException::withMessages(['programme' => 'A completed or archived programme cannot change.']);
            }
            $this->checkDates($data);
            if ($data['places'] < $this->placesTaken($programme)) {
                throw ValidationException::withMessages(['places' => 'More places are already taken than that. Choose at least '.$this->placesTaken($programme).'.']);
            }
            $programme->fill(array_intersect_key($data, array_flip(['title', 'summary', 'description', 'objectives', 'eligibility', 'admission', 'places',
                'per_mentor_limit', 'applications_open_on', 'applications_close_on', 'starts_on', 'ends_on'])));
            $changed = array_keys($programme->getDirty());
            $programme->save();
            $this->syncTopics($programme, $data['topics']);
            $this->audit->record('mentorship.programme.updated', $actor->user, $programme, metadata: ['programme_id' => $programme->id, 'fields' => $changed]);

            return $programme;
        });
    }

    /** A manager's move: publish, open, close, start, complete, suspend, resume, archive. */
    public function act(OrganisationMember $actor, string $programmeId, string $action, ?string $note = null): Programme
    {
        $programme = DB::transaction(function () use ($actor, $programmeId, $action, $note) {
            $programme = $this->managed($actor, $programmeId);
            $user = $actor->user;
            $today = self::today();
            match ($action) {
                'publish' => $this->publish($programme, $user),
                'open' => $this->guard($programme, [Programme::PUBLISHED, Programme::CLOSED], 'Applications can be opened only for a published programme, or one whose applications closed.', function () use ($programme, $today, $user) {
                    if ($programme->applications_close_on->toDateString() < $today) {
                        throw ValidationException::withMessages(['programme' => 'The closing date has passed. Move it to a later date first.']);
                    }
                    $this->move($programme, Programme::OPEN, 'applications_opened', $user);
                }),
                'close' => $this->guard($programme, [Programme::OPEN], 'Applications are not open.', fn () => $this->move($programme, Programme::CLOSED, 'applications_closed', $user)),
                'start' => $this->guard($programme, [Programme::PUBLISHED, Programme::OPEN, Programme::CLOSED], 'Only a published programme that has not started can start.',
                    fn () => $this->move($programme, Programme::ACTIVE, 'started', $user, ['started_at' => now()])),
                'complete' => $this->guard($programme, [Programme::ACTIVE], 'Only an active programme can be completed.', function () use ($programme, $today, $note, $user) {
                    if ($programme->ends_on->toDateString() > $today && blank($note)) {
                        throw ValidationException::withMessages(['note' => 'Say why the programme is completing before its end date. Participants see this.']);
                    }
                    $this->complete($programme, $user, $note);
                }),
                'suspend' => $this->guard($programme, [Programme::PUBLISHED, Programme::OPEN, Programme::CLOSED, Programme::ACTIVE], 'This programme cannot be suspended now.', function () use ($programme, $note, $user) {
                    $programme->forceFill(['suspended_from' => $programme->status, 'status_note' => $note ?: null]);
                    $this->move($programme, Programme::SUSPENDED, 'suspended', $user);
                }),
                'resume' => $this->guard($programme, [Programme::SUSPENDED], 'This programme is not suspended.', function () use ($programme, $user) {
                    $to = (string) $programme->suspended_from;
                    $programme->forceFill(['suspended_from' => null, 'status_note' => null]);
                    $this->move($programme, $to, 'resumed', $user);
                    $this->advance($programme);
                }),
                'archive' => $this->guard($programme, [Programme::COMPLETED], 'Only a completed programme can be archived.',
                    fn () => $this->move($programme, Programme::ARCHIVED, 'archived', $user, ['archived_at' => now()])),
                default => abort(404),
            };

            return $programme;
        });
        if ($action === 'complete') {
            $this->notices->afterCompletion($programme);
        }

        return $programme;
    }

    public function delete(OrganisationMember $actor, string $programmeId): void
    {
        DB::transaction(function () use ($actor, $programmeId) {
            $programme = $this->managed($actor, $programmeId);
            if ($programme->status !== Programme::DRAFT) {
                throw ValidationException::withMessages(['programme' => 'Only a draft can be deleted. Complete or archive a programme instead.']);
            }
            $this->audit->record('mentorship.programme.deleted', $actor->user, null, metadata: ['programme_id' => $programme->id, 'organisation_id' => $programme->organisation_id]);
            $programme->delete();
        });
    }

    /* Managers (P2) ---------------------------------------------------------------------------- */

    /** A manager adds another holder of the programme manager key; an admin adds anyone holding it. */
    public function addManager(OrganisationMember $actor, string $programmeId, string $memberId): void
    {
        DB::transaction(function () use ($actor, $programmeId, $memberId) {
            $programme = $this->find($actor, $programmeId, true);
            abort_unless($this->manages($actor, $programme) || $this->organisations->has($actor, Key::ADMIN), 403, 'Only this programme\'s managers or a mentorship administrator can add managers.');
            $target = OrganisationMember::whereKey($memberId)->where('organisation_id', $actor->organisation_id)->first();
            if ($target === null || ! $this->organisations->has($target, Key::PROGRAMME_MANAGER)) {
                throw ValidationException::withMessages(['member_id' => 'Choose a member who has the "Programme manager" permission.']);
            }
            if (Manager::where('programme_id', $programme->id)->where('organisation_member_id', $target->id)->exists()) {
                return;
            }
            $row = Manager::create(['programme_id' => $programme->id, 'organisation_member_id' => $target->id, 'added_by' => $actor->user_id, 'added_at' => now()]);
            $this->event($programme, 'manager', $row->id, null, 'added', 'manager_added', $actor->user);
        });
    }

    /** Admins remove managers, never the last one (P2). */
    public function removeManager(OrganisationMember $actor, string $programmeId, string $managerId): void
    {
        $this->organisations->require($actor, Key::ADMIN);
        DB::transaction(function () use ($actor, $programmeId, $managerId) {
            $programme = $this->find($actor, $programmeId, true);
            $row = Manager::whereKey($managerId)->where('programme_id', $programme->id)->first();
            abort_if($row === null, 404);
            if (Manager::where('programme_id', $programme->id)->count() <= 1) {
                throw ValidationException::withMessages(['manager' => 'A programme keeps at least one manager. Add another manager first.']);
            }
            $row->delete();
            $this->event($programme, 'manager', $row->id, 'added', 'removed', 'manager_removed', $actor->user);
        });
    }

    /* Programme mentors (P6, P9) -------------------------------------------------------------------- */

    /**
     * Affiliated mentors a manager may invite: active affiliation, Mentor role, a profile that is not
     * draft, hidden or archived, and no open invitation or place in this programme already.
     *
     * @return Collection<int, User>
     */
    public function invitableMentors(Programme $programme): Collection
    {
        $held = ProgrammeMentor::where('programme_id', $programme->id)->whereIn('status', [ProgrammeMentor::INVITED, ProgrammeMentor::ACTIVE])->pluck('user_id');
        $ids = MentorAffiliation::where('organisation_id', $programme->organisation_id)->where('status', MentorAffiliation::ACTIVE)->whereNotIn('user_id', $held)->pluck('user_id');

        return User::whereKey($ids)->where('status', User::STATUS_ACTIVE)->get()
            ->filter(fn (User $u) => $u->hasPermission('mentorship.mentor')
                && MentorProfile::where('user_id', $u->id)->whereIn('status', [MentorProfile::PUBLISHED, MentorProfile::PAUSED])->exists())
            ->sortBy(fn (User $u) => $u->full_name)->values();
    }

    public function inviteMentor(OrganisationMember $actor, string $programmeId, string $userId): ProgrammeMentor
    {
        try {
            $row = DB::transaction(function () use ($actor, $programmeId, $userId) {
                $programme = $this->managed($actor, $programmeId);
                if (! in_array($programme->phase(), [Programme::DRAFT, Programme::PUBLISHED, Programme::OPEN, Programme::CLOSED, Programme::ACTIVE], true)) {
                    throw ValidationException::withMessages(['user_id' => 'This programme has ended.']);
                }
                if (! $this->invitableMentors($programme)->contains('id', $userId)) {
                    throw ValidationException::withMessages(['user_id' => 'Choose one of your affiliated mentors who is not yet in this programme.']);
                }
                $row = ProgrammeMentor::create(['programme_id' => $programme->id, 'user_id' => $userId, 'status' => ProgrammeMentor::INVITED,
                    'invited_by' => $actor->user_id, 'invited_at' => now()]);
                $this->event($programme, 'mentor', $row->id, null, ProgrammeMentor::INVITED, 'mentor_invited', $actor->user);

                return $row;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'mentorship_programme_mentors_one_open')) {
                throw ValidationException::withMessages(['user_id' => 'This mentor is already invited to the programme.']);
            }
            throw $e;
        }
        $this->notices->mentorInvited($row->load(['user', 'programme.organisation']));

        return $row;
    }

    /** @return Collection<int, ProgrammeMentor> the mentor's invitations and programmes */
    public function forMentor(User $mentor): Collection
    {
        return ProgrammeMentor::with('programme.organisation:id,name')->where('user_id', $mentor->id)
            ->whereIn('status', [ProgrammeMentor::INVITED, ProgrammeMentor::ACTIVE])
            ->orderByRaw("CASE status WHEN 'invited' THEN 0 ELSE 1 END")->orderByDesc('invited_at')->limit(50)->get();
    }

    public function answerInvitation(User $mentor, string $rowId, bool $accept): ProgrammeMentor
    {
        return DB::transaction(function () use ($mentor, $rowId, $accept) {
            $row = ProgrammeMentor::whereKey($rowId)->where('user_id', $mentor->id)->where('status', ProgrammeMentor::INVITED)->lockForUpdate()->first();
            abort_if($row === null, 404);
            $programme = Programme::whereKey($row->programme_id)->lockForUpdate()->firstOrFail();
            if ($accept) {
                if (! $programme->isRunning() || ! MentorAffiliation::where('organisation_id', $programme->organisation_id)->where('user_id', $mentor->id)->where('status', MentorAffiliation::ACTIVE)->exists()) {
                    throw ValidationException::withMessages(['invitation' => 'This invitation can no longer be accepted.']);
                }
            }
            $to = $accept ? ProgrammeMentor::ACTIVE : ProgrammeMentor::DECLINED;
            $row->forceFill(['status' => $to, 'responded_at' => now()])->save();
            $this->event($programme, 'mentor', $row->id, ProgrammeMentor::INVITED, $to, $accept ? 'mentor_accepted' : 'mentor_declined', $mentor);

            return $row;
        });
    }

    /** The mentor leaves, or a manager ends their place (P9). */
    public function endMentor(User $actor, ProgrammeMentor $row, string $reason): void
    {
        $from = $row->status;
        $row->forceFill(['status' => ProgrammeMentor::LEFT, 'ended_at' => now(), 'end_reason' => $reason])->save();
        $programme = Programme::findOrFail($row->programme_id);
        $this->event($programme, 'mentor', $row->id, $from, ProgrammeMentor::LEFT, 'mentor_left', $actor);
        app(ProgrammeParticipants::class)->releaseMentor($programme, $row->user_id, $actor);
        app(ProgrammeSessions::class)->removePerson($programme, $row->user_id, $actor);
    }

    public function leaveAsMentor(User $mentor, string $rowId): void
    {
        DB::transaction(function () use ($mentor, $rowId) {
            $row = ProgrammeMentor::whereKey($rowId)->where('user_id', $mentor->id)->where('status', ProgrammeMentor::ACTIVE)->lockForUpdate()->first();
            abort_if($row === null, 404);
            $this->endMentor($mentor, $row, 'by_mentor');
            $this->notices->mentorLeftProgramme($row->load(['user', 'programme']));
        });
    }

    public function endMentorByManager(OrganisationMember $actor, string $programmeId, string $rowId): void
    {
        DB::transaction(function () use ($actor, $programmeId, $rowId) {
            $programme = $this->managed($actor, $programmeId);
            $row = ProgrammeMentor::whereKey($rowId)->where('programme_id', $programme->id)->whereIn('status', [ProgrammeMentor::INVITED, ProgrammeMentor::ACTIVE])->lockForUpdate()->first();
            abort_if($row === null, 404);
            $this->endMentor($actor->user, $row, 'by_manager');
        });
    }

    /** An affiliation ended or the Mentor role went (P9): every place in that organisation's programmes ends. */
    public function endForAffiliation(string $organisationId, string $userId, ?User $actor, string $reason): void
    {
        $rows = ProgrammeMentor::where('user_id', $userId)->whereIn('status', [ProgrammeMentor::INVITED, ProgrammeMentor::ACTIVE])
            ->whereIn('programme_id', Programme::where('organisation_id', $organisationId)->select('id'))->lockForUpdate()->get();
        foreach ($rows as $row) {
            $from = $row->status;
            $row->forceFill(['status' => ProgrammeMentor::LEFT, 'ended_at' => now(), 'end_reason' => $reason])->save();
            $programme = Programme::findOrFail($row->programme_id);
            $this->event($programme, 'mentor', $row->id, $from, ProgrammeMentor::LEFT, 'mentor_left', $actor);
            app(ProgrammeParticipants::class)->releaseMentor($programme, $userId, $actor);
            app(ProgrammeSessions::class)->removePerson($programme, $userId, $actor);
        }
    }

    /* The daily round -------------------------------------------------------------------------- */

    /** Date moves, the 14-day notice, lapsed confirmations and offers (Africa/Lusaka). Idempotent. */
    public function tick(): int
    {
        $moved = 0;
        $completed = [];
        foreach (Programme::whereIn('status', [Programme::PUBLISHED, Programme::OPEN, Programme::CLOSED, Programme::ACTIVE])->orderBy('id')->pluck('id') as $id) {
            DB::transaction(function () use ($id, &$moved, &$completed) {
                $programme = Programme::whereKey($id)->lockForUpdate()->first();
                if ($programme === null) {
                    return;
                }
                $before = $programme->status;
                $this->advance($programme);
                if ($programme->status !== $before) {
                    $moved++;
                    if ($programme->status === Programme::COMPLETED) {
                        $completed[] = $programme;
                    }
                }
            });
        }
        foreach ($completed as $programme) {
            $this->notices->afterCompletion($programme);
        }
        $this->sendEndingNotices();

        return $moved + app(ProgrammeParticipants::class)->lapse();
    }

    /** Moves a programme along its dates (never a suspended, draft or finished one). */
    public function advance(Programme $programme): void
    {
        $today = self::today();
        if ($programme->status === Programme::PUBLISHED && $programme->applications_open_on->toDateString() <= $today && $programme->applications_close_on->toDateString() >= $today
            && $programme->starts_on->toDateString() > $today) {
            $this->move($programme, Programme::OPEN, 'applications_opened', null);
        }
        if ($programme->status === Programme::OPEN && $programme->applications_close_on->toDateString() < $today) {
            $this->move($programme, Programme::CLOSED, 'applications_closed', null);
        }
        if (in_array($programme->status, [Programme::PUBLISHED, Programme::OPEN, Programme::CLOSED], true) && $programme->starts_on->toDateString() <= $today) {
            $this->move($programme, Programme::ACTIVE, 'started', null, ['started_at' => now()]);
        }
        if ($programme->status === Programme::ACTIVE && $programme->ends_on->toDateString() <= $today) {
            $this->complete($programme, null, null);
        }
    }

    private function sendEndingNotices(): void
    {
        $by = now(self::ZONE)->addDays(Programme::ENDING_NOTICE_DAYS)->toDateString();
        foreach (Programme::where('status', Programme::ACTIVE)->whereNull('ending_notice_sent_at')->where('ends_on', '<=', $by)->orderBy('id')->limit(200)->get() as $programme) {
            $programme->forceFill(['ending_notice_sent_at' => now()])->save();
            $this->notices->endingSoon($programme->load('organisation'));
        }
    }

    /* Ending ------------------------------------------------------------------------------------ */

    /**
     * P8: the programme completes; its mentorships complete with it (`programme_completed`), participants are
     * completed, waiting applications are cancelled and programme mentors' places end.
     */
    public function complete(Programme $programme, ?User $actor, ?string $note): void
    {
        $programme->forceFill(['status_note' => $note ?: null]);
        $this->move($programme, Programme::COMPLETED, 'completed', $actor, ['completed_at' => now()]);
        // M7.7b (P11): its upcoming sessions are cancelled (`programme_ended`).
        app(ProgrammeSessions::class)->cancelForProgramme($programme, $actor);
        app(ProgrammeParticipants::class)->endAll($programme, $actor, 'programme_completed', Member::COMPLETED);
        foreach (ProgrammeMentor::where('programme_id', $programme->id)->whereIn('status', [ProgrammeMentor::INVITED, ProgrammeMentor::ACTIVE])->lockForUpdate()->get() as $row) {
            $from = $row->status;
            $row->forceFill(['status' => ProgrammeMentor::LEFT, 'ended_at' => now(), 'end_reason' => 'programme_ended'])->save();
            $this->event($programme, 'mentor', $row->id, $from, ProgrammeMentor::LEFT, 'mentor_left', $actor);
        }
    }

    /** Before an organisation is deleted (§4.4): its programmes' open mentorships end (`programme_closed`). */
    public function closeForOrganisation(string $organisationId, ?User $actor): void
    {
        foreach (Programme::where('organisation_id', $organisationId)->lockForUpdate()->get() as $programme) {
            app(ProgrammeParticipants::class)->endAll($programme, $actor, 'programme_closed', Member::COMPLETED);
        }
        // The mentorships stay with both people; their programme link goes now, before the organisation's
        // cascades, so the `organisation_id` and `programme_id` actions do not meet on one row.
        Mentorship::whereIn('programme_id', Programme::where('organisation_id', $organisationId)->select('id'))->update(['programme_id' => null]);
        // M7.7b: assignments and shares lose their resource link before the resources go, for the same reason.
        ProgrammeDelivery::clearForOrganisation($organisationId);
    }

    /* Internals -------------------------------------------------------------------------------- */

    private function publish(Programme $programme, User $actor): void
    {
        if ($programme->status !== Programme::DRAFT) {
            throw ValidationException::withMessages(['programme' => 'Only a draft can be published.']);
        }
        $organisation = Organisation::whereKey($programme->organisation_id)->firstOrFail();
        if ($organisation->mentorship_mode !== 'offers') {
            throw ValidationException::withMessages(['programme' => 'Only an organisation that offers mentorship can publish programmes.']);
        }
        if ($reason = $this->organisations->blockedReason($organisation)) {
            throw ValidationException::withMessages(['programme' => $reason]);
        }
        if (! $this->organisations->visible($organisation, OrganisationMentorshipProfile::where('organisation_id', $organisation->id)->first())) {
            throw ValidationException::withMessages(['programme' => 'Publish your organisation\'s mentorship profile first, so people can see who runs the programme.']);
        }
        if (! ProgrammeMentor::where('programme_id', $programme->id)->where('status', ProgrammeMentor::ACTIVE)->exists()) {
            throw ValidationException::withMessages(['programme' => 'At least one affiliated mentor must accept a place in the programme before it is published.']);
        }
        if ($programme->applications_close_on->toDateString() < self::today()) {
            throw ValidationException::withMessages(['applications_close_on' => 'The closing date for applications has passed. Choose new dates first.']);
        }
        $this->move($programme, Programme::PUBLISHED, 'published', $actor, ['published_at' => now()]);
        $this->advance($programme);
    }

    /** @param list<string> $allowed */
    private function guard(Programme $programme, array $allowed, string $message, callable $then): void
    {
        if (! in_array($programme->status, $allowed, true)) {
            throw ValidationException::withMessages(['programme' => $message]);
        }
        $then();
    }

    /** @param array<string, mixed> $data */
    private function checkDates(array $data): void
    {
        $open = Carbon::parse($data['applications_open_on']);
        $close = Carbon::parse($data['applications_close_on']);
        $starts = Carbon::parse($data['starts_on']);
        $ends = Carbon::parse($data['ends_on']);
        if ($close->lt($open)) {
            throw ValidationException::withMessages(['applications_close_on' => 'Applications must close on or after the day they open.']);
        }
        if ($starts->lt($open)) {
            throw ValidationException::withMessages(['starts_on' => 'The programme cannot start before applications open.']);
        }
        if ($ends->lte($starts)) {
            throw ValidationException::withMessages(['ends_on' => 'The programme must end after it starts.']);
        }
        if ($ends->gt($starts->copy()->addMonthsNoOverflow(Programme::MAX_MONTHS))) {
            throw ValidationException::withMessages(['ends_on' => 'A programme lasts at most '.Programme::MAX_MONTHS.' months.']);
        }
    }

    /** @param list<string> $topics */
    private function syncTopics(Programme $programme, array $topics): void
    {
        $topics = array_values(array_unique($topics));
        $current = $programme->topics()->pluck('mentor_topics.id')->all();
        $ok = MentorTopic::whereKey($topics)->get(['id', 'status'])->filter(fn ($t) => $t->status === MentorTopic::ACTIVE || in_array($t->id, $current, true))->count();
        if (count($topics) < 1 || count($topics) > Programme::MAX_TOPICS || $ok !== count($topics)) {
            throw ValidationException::withMessages(['topics' => 'Choose 1 to '.Programme::MAX_TOPICS.' topics that are available.']);
        }
        $programme->topics()->sync($topics);
    }

    /** @param array<string, mixed> $fields */
    private function move(Programme $programme, string $to, string $event, ?User $actor, array $fields = []): void
    {
        $from = $programme->status;
        $programme->forceFill(['status' => $to] + $fields)->save();
        $this->event($programme, 'programme', $programme->id, $from, $to, $event, $actor);
    }

    public function event(Programme $programme, string $subject, string $subjectId, ?string $from, string $to, string $event, ?User $actor): void
    {
        MentorshipProgrammeEvent::create(['programme_id' => $programme->id, 'subject' => $subject, 'subject_id' => $subjectId,
            'from_status' => $from, 'to_status' => $to, 'event' => $event, 'actor_id' => $actor?->id]);
        $this->audit->record("mentorship.programme.{$event}", $actor, null, $from === null ? null : ['status' => $from], ['status' => $to], [
            'programme_id' => $programme->id, 'organisation_id' => $programme->organisation_id, $subject.'_id' => $subjectId,
        ]);
    }
}
