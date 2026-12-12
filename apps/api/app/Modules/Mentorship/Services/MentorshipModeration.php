<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipAppeal as Appeal;
use App\Modules\Mentorship\Models\MentorshipMaterial;
use App\Modules\Mentorship\Models\MentorshipModerationAction as Action;
use App\Modules\Mentorship\Models\MentorshipProgramme;
use App\Modules\Mentorship\Models\MentorshipProgrammeManager;
use App\Modules\Mentorship\Models\MentorshipReport as Report;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Mentorship\Notifications\MentorshipNotice;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Moderation in mentorship (M7.9a, T7, T8, D-199), on the M3.6 pattern: proportionate actions, each with a reason
 * the person sees, audited and emailed (the email cannot be turned off); one appeal per restricting action,
 * decided by a different moderator who did not take it, is not the person concerned and is not a member of the
 * organisation concerned. Reversals are new actions that point to the one they reverse.
 */
class MentorshipModeration
{
    public function __construct(private readonly AuditLogger $audit, private readonly Mentorships $mentorships) {}

    /**
     * @param  array{action: string, target_id: string, reason: string, report_id?: ?string}  $data
     */
    public function act(User $moderator, array $data): Action
    {
        $actionName = $data['action'];
        $type = Action::ACTIONS[$actionName] ?? abort(422, 'Choose an action.');
        $reason = trim($data['reason']);
        $reportId = $data['report_id'] ?? null;

        [$action, $tell] = DB::transaction(function () use ($moderator, $actionName, $type, $data, $reason, $reportId) {
            if ($reportId !== null) {
                Report::whereKey($reportId)->lockForUpdate()->firstOrFail();
            }
            [$subjectId, $organisationId, $tell] = match ($type) {
                'person' => $this->warn($data['target_id']),
                'mentor_profile' => $this->profile($moderator, $actionName, $data['target_id'], $reason),
                'mentorship' => $this->mentorship($moderator, $actionName, $data['target_id']),
                'material' => $this->material($actionName, $data['target_id'], $reason),
                'programme' => $this->programme($actionName, $data['target_id'], $reason),
            };
            $action = Action::create([
                'target_type' => $type, 'target_id' => $data['target_id'], 'subject_id' => $subjectId, 'organisation_id' => $organisationId,
                'action' => $actionName, 'reason' => $reason, 'moderator_id' => $moderator->id, 'report_id' => $reportId,
                'reverses_id' => $this->reversed($type, $data['target_id'], $actionName),
            ]);
            $this->closeReports($moderator, $action, $reportId);
            $this->audit->record('mentorship.moderated', $moderator, $action, metadata: [
                'action_id' => $action->id, 'action' => $actionName, 'target_type' => $type, 'target_id' => $data['target_id'], 'report_id' => $reportId,
            ]);

            return [$action, $tell];
        });
        $this->notify($action, $tell);

        return $action;
    }

    /** The person concerned (or a programme's managers, or an organisation's content managers) asks for a review. */
    public function appeal(User $user, string $actionId, string $message): Appeal
    {
        return DB::transaction(function () use ($user, $actionId, $message) {
            $action = Action::whereKey($actionId)->lockForUpdate()->first();
            abort_if($action === null || ! $this->concerns($action, $user), 404);
            if (! in_array($action->action, Action::RESTRICTING, true) || $action->reversal()->exists()) {
                abort(409, 'This action can no longer be appealed.');
            }
            if (Appeal::where('action_id', $action->id)->exists()) {
                abort(409, 'A review of this action has already been requested.');
            }
            $appeal = Appeal::create(['action_id' => $action->id, 'submitted_by' => $user->id, 'message' => trim($message)]);
            $this->audit->record('mentorship.appealed', $user, $appeal, metadata: ['appeal_id' => $appeal->id, 'action_id' => $action->id]);

            return $appeal;
        });
    }

    public function decideAppeal(User $moderator, string $appealId, string $decision, string $reason): Appeal
    {
        [$appeal, $tell] = DB::transaction(function () use ($moderator, $appealId, $decision, $reason) {
            $appeal = Appeal::with('action')->whereKey($appealId)->lockForUpdate()->firstOrFail();
            abort_if($appeal->status !== Appeal::PENDING, 409, 'This appeal has already been decided.');
            $action = $appeal->action;
            abort_if($action->moderator_id === $moderator->id, 403, 'You took this action, so another moderator must decide the appeal.');
            abort_if($action->subject_id === $moderator->id || $appeal->submitted_by === $moderator->id, 403, 'This action concerns you, so another moderator must decide the appeal.');
            if ($action->organisation_id !== null && OrganisationMember::where('organisation_id', $action->organisation_id)->where('user_id', $moderator->id)->exists()) {
                abort(403, 'You belong to this organisation, so another moderator must decide the appeal.');
            }
            $appeal->forceFill(['status' => $decision, 'decided_by' => $moderator->id, 'decision_reason' => trim($reason), 'decided_at' => now()])->save();
            $tell = $this->recipients($action);
            if ($decision === 'overturned') {
                $undo = Action::UNDO[$action->action];
                [, , $tell] = match ($action->target_type) {
                    'mentor_profile' => $this->profile($moderator, $undo, $action->target_id, ''),
                    'mentorship' => $this->mentorship($moderator, $undo, $action->target_id),
                    'material' => $this->material($undo, $action->target_id, ''),
                    'programme' => $this->programme($undo, $action->target_id, ''),
                };
                $reversal = Action::create([
                    'target_type' => $action->target_type, 'target_id' => $action->target_id, 'subject_id' => $action->subject_id, 'organisation_id' => $action->organisation_id,
                    'action' => $undo, 'reason' => 'Review upheld the request: '.trim($reason), 'moderator_id' => $moderator->id, 'reverses_id' => $action->id,
                ]);
                $this->audit->record('mentorship.moderated', $moderator, $reversal, metadata: ['action_id' => $reversal->id, 'action' => $undo, 'reverses' => $action->id]);
            }
            $this->audit->record('mentorship.appeal_decided', $moderator, $appeal, metadata: ['appeal_id' => $appeal->id, 'decision' => $decision]);

            return [$appeal, $tell];
        });
        $line = $decision === 'overturned'
            ? 'A different moderator reviewed it and reversed the action. Reason: '.$appeal->decision_reason
            : 'A different moderator reviewed it and kept the action in place. Reason: '.$appeal->decision_reason;
        Notification::send($tell, MentorshipNotice::make('mentorship_appeal_decided', 'Your request for review has been decided',
            ['You asked YTP to review a moderation decision about '.$this->what($appeal->action).'.', $line], '/app/mentorship/moderation'));

        return $appeal;
    }

    /** The moderation actions that concern a person, with their appeals (for "Moderation notices" and the download). @return list<array<string, mixed>> */
    public function forPerson(User $user): array
    {
        return Action::with(['appeal', 'reversal'])->where(fn ($q) => $q->where('subject_id', $user->id)
            ->orWhere(fn ($p) => $p->where('target_type', 'programme')->whereIn('target_id', $this->managedProgrammes($user)))
            ->orWhere(fn ($m) => $m->where('target_type', 'material')->whereNull('subject_id')->whereIn('organisation_id', $this->contentOrganisations($user))))
            ->orderByDesc('created_at')->limit(200)->get()
            ->map(fn (Action $a) => [
                'id' => $a->id, 'action' => $a->action, 'what' => $this->what($a), 'reason' => $a->reason, 'created_at' => $a->created_at->toIso8601ZuluString(),
                'reversed' => $a->reversal !== null,
                'appeal' => $a->appeal ? ['status' => $a->appeal->status, 'message' => $a->appeal->message, 'decision_reason' => $a->appeal->decision_reason,
                    'decided_at' => $a->appeal->decided_at?->toIso8601ZuluString()] : null,
                'can_appeal' => in_array($a->action, Action::RESTRICTING, true) && $a->reversal === null && $a->appeal === null,
            ])->all();
    }

    /** Recent actions and pending appeals, for staff. @return array<string, mixed> */
    public function staffLists(User $moderator): array
    {
        return [
            'appeals' => Appeal::with(['action.moderator:id,first_name,last_name', 'submitter:id,first_name,last_name'])->where('status', Appeal::PENDING)
                ->orderBy('created_at')->limit(100)->get()->map(fn (Appeal $p) => [
                    'id' => $p->id, 'message' => $p->message, 'submitted_by' => $p->submitter?->full_name ?? 'Deleted account', 'created_at' => $p->created_at->toIso8601ZuluString(),
                    'action' => ['id' => $p->action->id, 'action' => $p->action->action, 'what' => $this->what($p->action), 'reason' => $p->action->reason,
                        'moderator' => $p->action->moderator?->full_name ?? 'Deleted account', 'created_at' => $p->action->created_at->toIso8601ZuluString()],
                    'can_decide' => $p->action->moderator_id !== $moderator->id && $p->action->subject_id !== $moderator->id && $p->submitted_by !== $moderator->id,
                ])->all(),
            'actions' => Action::with('moderator:id,first_name,last_name')->orderByDesc('created_at')->limit(100)->get()->map(fn (Action $a) => [
                'id' => $a->id, 'action' => $a->action, 'what' => $this->what($a), 'reason' => $a->reason, 'target_type' => $a->target_type, 'target_id' => $a->target_id,
                'moderator' => $a->moderator?->full_name ?? 'Deleted account', 'created_at' => $a->created_at->toIso8601ZuluString(),
            ])->all(),
        ];
    }

    /* Effects ----------------------------------------------------------------------------------------- */

    /** @return array{0: ?string, 1: ?string, 2: Collection<int, User>} */
    private function warn(string $userId): array
    {
        $user = User::find($userId);
        abort_if($user === null, 404);

        return [$user->id, null, collect([$user])];
    }

    /** @return array{0: ?string, 1: ?string, 2: Collection<int, User>} */
    private function profile(User $moderator, string $action, string $profileId, string $reason): array
    {
        $profile = MentorProfile::whereKey($profileId)->lockForUpdate()->first();
        abort_if($profile === null, 404);
        if ($action === 'hide_profile') {
            abort_if($profile->status === MentorProfile::HIDDEN, 409, 'This profile is already hidden.');
            $profile->forceFill(['status' => MentorProfile::HIDDEN, 'hidden_reason' => mb_substr($reason, 0, 500)])->save();
        } else {
            abort_if($profile->status !== MentorProfile::HIDDEN, 409, 'This profile is not hidden.');
            // The mentor republishes it when ready.
            $profile->forceFill(['status' => MentorProfile::PAUSED, 'hidden_reason' => null])->save();
        }
        $this->audit->record('mentorship.profile.'.($action === 'hide_profile' ? 'hidden' : 'restored'), $moderator, $profile, metadata: ['profile_id' => $profile->id]);

        return [$profile->user_id, null, User::whereKey($profile->user_id)->get()];
    }

    /** @return array{0: ?string, 1: ?string, 2: Collection<int, User>} */
    private function mentorship(User $moderator, string $action, string $mentorshipId): array
    {
        $m = Mentorship::whereKey($mentorshipId)->lockForUpdate()->first();
        abort_if($m === null, 404);
        match ($action) {
            'suspend_mentorship' => $m->isOpen() ? $this->mentorships->suspendForModeration($m, $moderator) : abort(409, 'Only an active or paused mentorship can be suspended.'),
            'end_mentorship' => ($m->isOpen() || $m->status === Mentorship::SUSPENDED) ? $this->mentorships->endForModeration($m, $moderator) : abort(409, 'This mentorship has already ended.'),
            'reinstate_mentorship' => ($m->status === Mentorship::SUSPENDED || ($m->status === Mentorship::TERMINATED && $m->end_reason === 'moderation'))
                ? $this->mentorships->reinstateForModeration($m, $moderator) : abort(409, 'Only a mentorship suspended or ended by moderation can be reinstated.'),
        };

        // The mentor is the subject; both people are told.
        return [$m->mentor_id, $m->organisation_id, User::whereIn('id', array_filter([$m->mentor_id, $m->mentee_id]))->get()];
    }

    /** @return array{0: ?string, 1: ?string, 2: Collection<int, User>} */
    private function material(string $action, string $materialId, string $reason): array
    {
        $material = MentorshipMaterial::whereKey($materialId)->lockForUpdate()->first();
        abort_if($material === null, 404);
        if ($action === 'hide_material') {
            abort_if($material->isHidden(), 409, 'This material is already hidden.');
            $material->forceFill(['hidden_at' => now(), 'hidden_reason' => $reason])->save();
        } else {
            abort_if(! $material->isHidden(), 409, 'This material is not hidden.');
            $material->forceFill(['hidden_at' => null, 'hidden_reason' => null])->save();
        }
        $tell = $material->owner_user_id !== null
            ? User::whereKey($material->owner_user_id)->get()
            : $this->holders((string) $material->owner_organisation_id, Key::CONTENT_MANAGER);

        return [$material->owner_user_id, $material->owner_organisation_id, $tell];
    }

    /** @return array{0: ?string, 1: ?string, 2: Collection<int, User>} */
    private function programme(string $action, string $programmeId, string $reason): array
    {
        $programme = MentorshipProgramme::whereKey($programmeId)->lockForUpdate()->first();
        abort_if($programme === null, 404);
        if ($action === 'hide_programme') {
            abort_if($programme->moderation_hidden_at !== null, 409, 'This programme is already hidden.');
            $programme->forceFill(['moderation_hidden_at' => now(), 'moderation_reason' => $reason])->save();
        } else {
            abort_if($programme->moderation_hidden_at === null, 409, 'This programme is not hidden.');
            $programme->forceFill(['moderation_hidden_at' => null, 'moderation_reason' => null])->save();
        }

        return [null, $programme->organisation_id, $this->programmeManagers($programme)];
    }

    /* Helpers ----------------------------------------------------------------------------------------- */

    /** Restricting actions close the open reports on their target; any action closes the report it came from. */
    private function closeReports(User $moderator, Action $action, ?string $reportId): void
    {
        $fields = ['status' => Report::ACTIONED, 'handled_by' => $moderator->id, 'handled_at' => now(), 'updated_at' => now()];
        if ($reportId !== null) {
            Report::whereKey($reportId)->where('status', Report::OPEN)->update($fields);
        }
        if (in_array($action->action, Action::RESTRICTING, true)) {
            $type = $action->target_type === 'mentor_profile' ? 'mentor_profile' : $action->target_type;
            Report::where('status', Report::OPEN)->where('target_type', $type)->where('target_id', $action->target_id)->update($fields);
        }
    }

    /** For a restoring action, the latest restricting action on the target it undoes. */
    private function reversed(string $type, string $targetId, string $action): ?string
    {
        $undone = array_keys(array_filter(Action::UNDO, fn ($undo) => $undo === $action));
        if ($undone === []) {
            return null;
        }

        return Action::where('target_type', $type)->where('target_id', $targetId)->whereIn('action', $undone)
            ->whereDoesntHave('reversal')->orderByDesc('created_at')->value('id');
    }

    /** Who an action concerns: its subject, a programme's managers, or an organisation's content managers. */
    private function concerns(Action $action, User $user): bool
    {
        return $this->recipients($action)->contains(fn (User $u) => $u->id === $user->id);
    }

    /** @return Collection<int, User> */
    private function recipients(Action $action): Collection
    {
        return match (true) {
            $action->target_type === 'programme' => ($p = MentorshipProgramme::find($action->target_id)) ? $this->programmeManagers($p) : collect(),
            $action->target_type === 'material' && $action->subject_id === null && $action->organisation_id !== null => $this->holders($action->organisation_id, Key::CONTENT_MANAGER),
            $action->subject_id !== null => User::whereKey($action->subject_id)->get(),
            default => collect(),
        };
    }

    /** @return Collection<int, User> */
    private function programmeManagers(MentorshipProgramme $programme): Collection
    {
        return MentorshipProgrammeManager::with('member.user')->where('programme_id', $programme->id)->get()->pluck('member.user')->filter()->values();
    }

    /** @return Collection<int, User> */
    private function holders(string $organisationId, string $key): Collection
    {
        return OrganisationMember::with('user')->where('organisation_id', $organisationId)
            ->whereIn('id', Key::where('permission', $key)->select('organisation_member_id'))->get()->pluck('user')->filter()->values();
    }

    /** @return Builder|\Illuminate\Database\Eloquent\Builder<MentorshipProgrammeManager> */
    private function managedProgrammes(User $user)
    {
        return MentorshipProgrammeManager::whereIn('organisation_member_id', OrganisationMember::where('user_id', $user->id)->select('id'))->select('programme_id');
    }

    /** @return \Illuminate\Database\Eloquent\Builder<OrganisationMember> */
    private function contentOrganisations(User $user)
    {
        return OrganisationMember::where('user_id', $user->id)
            ->whereIn('id', Key::where('permission', Key::CONTENT_MANAGER)->select('organisation_member_id'))->select('organisation_id');
    }

    /** Plain words for what an action was about, without naming anyone else. */
    private function what(Action $action): string
    {
        return match ($action->target_type) {
            'person' => 'your conduct in mentorship',
            'mentor_profile' => 'your mentor profile',
            'mentorship' => 'a mentorship',
            'material' => 'the material "'.(MentorshipMaterial::whereKey($action->target_id)->value('title') ?? 'deleted item').'"',
            'programme' => 'the programme "'.(MentorshipProgramme::whereKey($action->target_id)->value('title') ?? 'deleted programme').'"',
        };
    }

    /** @param Collection<int, User> $tell */
    private function notify(Action $action, Collection $tell): void
    {
        $lines = match ($action->action) {
            'warn_person' => ['YTP has sent you a warning about your conduct in mentorship.'],
            'hide_profile' => ['YTP has hidden your mentor profile while it is reviewed. Mentees cannot find or ask you now.'],
            'restore_profile' => ['YTP has restored your mentor profile. It is paused; publish it again when you are ready.'],
            'suspend_mentorship' => ['YTP has suspended one of your mentorships while a concern is reviewed. Upcoming sessions are cancelled and nothing can be added until the review ends.'],
            'reinstate_mentorship' => ['YTP has reinstated one of your mentorships. You can carry on in YTP.'],
            'end_mentorship' => ['YTP has ended one of your mentorships after a review.'],
            'hide_material' => ['YTP has hidden '.$this->what($action).'. Only its owner can open it, and it cannot be shared.'],
            'restore_material' => ['YTP has restored '.$this->what($action).'.'],
            'hide_programme' => ['YTP has hidden '.$this->what($action).' from mentees. It takes no new applications; running mentorships continue.'],
            'restore_programme' => ['YTP has restored '.$this->what($action).'.'],
        };
        $lines[] = 'Reason: '.$action->reason;
        if (in_array($action->action, Action::RESTRICTING, true)) {
            $lines[] = 'If you think this is wrong, you can ask for a review once, from "Moderation notices" in YTP. A different moderator will decide.';
        }
        Notification::send($tell, MentorshipNotice::make('mentorship_moderation', 'A YTP moderation decision about '.$this->what($action), $lines, '/app/mentorship/moderation'));
    }
}
