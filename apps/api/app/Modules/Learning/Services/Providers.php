<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningProvider as Provider;
use App\Modules\Learning\Models\LearningProviderEvent as Event;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Learning providers (M8.2, M8_1_DESIGN §6 and §11, D-214). Every move checks the actor and the current state
 * under a row lock, writes a history row and an audit entry.
 *  - Trainers holding `learning.provide` create their record, approved at once (Z6); losing the Training
 *    Partner role withdraws it.
 *  - Organisations must be verified and not suspended; an owner or learning manager asks; staff with
 *    `learning.providers.manage` approve or refuse with a reason, and may suspend and reinstate.
 */
class Providers
{
    public function __construct(private readonly AuditLogger $audit, private readonly LearningKeys $keys) {}

    // ---- Trainers -------------------------------------------------------------------------------

    public function trainerRecord(User $user): ?Provider
    {
        return Provider::where('user_id', $user->id)->first();
    }

    /**
     * Create the trainer's record, or reopen it after they withdrew it.
     *
     * @param  array{public_name: string, about?: ?string}  $data
     */
    public function createTrainer(User $user, array $data): Provider
    {
        return DB::transaction(function () use ($user, $data) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $provider = Provider::where('user_id', $user->id)->lockForUpdate()->first();
            if ($provider === null) {
                $provider = Provider::create([
                    'user_id' => $user->id, 'public_name' => $data['public_name'], 'about' => $data['about'] ?? null,
                    'status' => Provider::APPROVED, 'requested_by' => $user->id, 'decided_at' => now(),
                ]);
                $this->log($provider, $user, 'created', null, Provider::APPROVED);
                $this->audit->record('learning.provider.created', $user, $provider, null, ['status' => Provider::APPROVED, 'public_name' => $provider->public_name], ['kind' => 'trainer']);

                return $provider;
            }
            if ($provider->status !== Provider::WITHDRAWN) {
                throw ValidationException::withMessages(['public_name' => $provider->status === Provider::SUSPENDED
                    ? 'Your provider record is suspended by YTP.' : 'You already have a provider record.']);
            }
            $provider->forceFill([
                'public_name' => $data['public_name'], 'about' => $data['about'] ?? null, 'status' => Provider::APPROVED,
                'decided_by' => null, 'decided_at' => now(), 'reason' => null,
            ])->save();
            $this->log($provider, $user, 'rerequested', Provider::WITHDRAWN, Provider::APPROVED);
            $this->audit->record('learning.provider.reopened', $user, $provider, ['status' => Provider::WITHDRAWN], ['status' => Provider::APPROVED], ['kind' => 'trainer']);

            return $provider;
        });
    }

    /** @param  array{public_name?: string, about?: ?string}  $data */
    public function updateTrainer(User $user, array $data): Provider
    {
        return DB::transaction(function () use ($user, $data) {
            $provider = Provider::where('user_id', $user->id)->lockForUpdate()->first();
            abort_if($provider === null, 404);
            abort_unless($provider->status === Provider::APPROVED, 422, $this->notEditable($provider));

            return $this->applyDetails($provider, $user, $data);
        });
    }

    public function withdrawTrainer(User $user): Provider
    {
        return DB::transaction(function () use ($user) {
            $provider = Provider::where('user_id', $user->id)->lockForUpdate()->first();
            abort_if($provider === null, 404);
            abort_unless($provider->status === Provider::APPROVED, 422, 'Only an active provider record can be withdrawn.');

            return $this->move($provider, $user, Provider::WITHDRAWN, 'withdrawn', 'Withdrawn by the trainer.');
        });
    }

    /** The Training Partner role was removed: the trainer's record is withdrawn (§11.1). */
    public function withdrawForRoleLoss(string $userId, ?User $actor): void
    {
        $provider = Provider::where('user_id', $userId)->lockForUpdate()->first();
        if ($provider === null || in_array($provider->status, Provider::ENDED, true)) {
            return;
        }
        $this->move($provider, $actor, Provider::WITHDRAWN, 'withdrawn', 'The Training Partner role was removed.');
    }

    // ---- Organisations --------------------------------------------------------------------------

    public function organisationRecord(string $organisationId): ?Provider
    {
        return Provider::where('organisation_id', $organisationId)->first();
    }

    /** Null when the organisation may ask to become a provider now; otherwise why not. */
    public function blockedReason(Organisation $organisation): ?string
    {
        if ($organisation->isSuspended()) {
            return 'This organisation is suspended by YTP.';
        }
        if (! $organisation->isVerified()) {
            return 'Only organisations verified by YTP can become learning providers.';
        }

        return null;
    }

    /** @param  array{public_name: string, about?: ?string}  $data */
    public function request(OrganisationMember $actor, array $data): Provider
    {
        abort_unless($this->keys->canManage($actor), 403, 'Only an owner or a learning manager can ask for this.');

        $provider = DB::transaction(function () use ($actor, $data) {
            $organisation = Organisation::whereKey($actor->organisation_id)->lockForUpdate()->firstOrFail();
            if (($why = $this->blockedReason($organisation)) !== null) {
                throw ValidationException::withMessages(['public_name' => $why]);
            }
            $provider = Provider::where('organisation_id', $organisation->id)->lockForUpdate()->first();
            if ($provider === null) {
                $provider = Provider::create([
                    'organisation_id' => $organisation->id, 'public_name' => $data['public_name'], 'about' => $data['about'] ?? null,
                    'status' => Provider::REQUESTED, 'requested_by' => $actor->user_id,
                ]);
                $this->log($provider, $actor->user, 'requested', null, Provider::REQUESTED);
            } elseif (in_array($provider->status, Provider::ENDED, true)) {
                $from = $provider->status;
                $provider->forceFill([
                    'public_name' => $data['public_name'], 'about' => $data['about'] ?? null, 'status' => Provider::REQUESTED,
                    'requested_by' => $actor->user_id, 'decided_by' => null, 'decided_at' => null, 'reason' => null,
                ])->save();
                $this->log($provider, $actor->user, 'rerequested', $from, Provider::REQUESTED);
            } else {
                throw ValidationException::withMessages(['public_name' => match ($provider->status) {
                    Provider::REQUESTED => 'Your request is already waiting for YTP.',
                    Provider::SUSPENDED => 'Your provider record is suspended by YTP.',
                    default => 'This organisation is already a learning provider.',
                }]);
            }
            $this->audit->record('learning.provider.requested', $actor->user, $provider, null, ['status' => Provider::REQUESTED, 'public_name' => $provider->public_name], ['organisation_id' => $organisation->id]);

            return $provider;
        });

        return $provider;
    }

    /** @param  array{public_name?: string, about?: ?string}  $data */
    public function updateOrganisation(OrganisationMember $actor, array $data): Provider
    {
        abort_unless($this->keys->canManage($actor), 403, 'Only an owner or a learning manager can change this.');

        return DB::transaction(function () use ($actor, $data) {
            $provider = Provider::where('organisation_id', $actor->organisation_id)->lockForUpdate()->first();
            abort_if($provider === null, 404);
            abort_unless(in_array($provider->status, [Provider::REQUESTED, Provider::APPROVED], true), 422, $this->notEditable($provider));

            return $this->applyDetails($provider, $actor->user, $data);
        });
    }

    public function withdrawOrganisation(OrganisationMember $actor): Provider
    {
        abort_unless($this->keys->canManage($actor), 403, 'Only an owner or a learning manager can withdraw this.');

        return DB::transaction(function () use ($actor) {
            $provider = Provider::where('organisation_id', $actor->organisation_id)->lockForUpdate()->first();
            abort_if($provider === null, 404);
            abort_unless(in_array($provider->status, [Provider::REQUESTED, Provider::APPROVED], true), 422, 'Only a waiting request or an active provider can be withdrawn.');

            return $this->move($provider, $actor->user, Provider::WITHDRAWN, 'withdrawn', 'Withdrawn by the organisation.');
        });
    }

    // ---- Staff ----------------------------------------------------------------------------------

    public function approve(User $staff, string $id): Provider
    {
        return $this->decide($staff, $id, 'approved', function (Provider $p) use ($staff) {
            abort_unless($p->status === Provider::REQUESTED, 422, 'Only a waiting request can be approved.');
            if ($p->organisation_id !== null) {
                $organisation = Organisation::findOrFail($p->organisation_id);
                abort_if(($why = $this->blockedReason($organisation)) !== null, 422, $why ?? '');
            }

            return $this->move($p, $staff, Provider::APPROVED, 'approved', null);
        });
    }

    public function refuse(User $staff, string $id, string $reason): Provider
    {
        return $this->decide($staff, $id, 'refused', function (Provider $p) use ($staff, $reason) {
            abort_unless($p->status === Provider::REQUESTED, 422, 'Only a waiting request can be refused.');

            return $this->move($p, $staff, Provider::REFUSED, 'refused', $reason);
        });
    }

    /** M8.10 (N10): moderation suspends through here too, and sends its own notice instead (`$notify` false). */
    public function suspend(User $staff, string $id, string $reason, bool $notify = true): Provider
    {
        return $this->decide($staff, $id, 'suspended', function (Provider $p) use ($staff, $reason) {
            abort_unless($p->status === Provider::APPROVED, 422, 'Only an active provider can be suspended.');

            return $this->move($p, $staff, Provider::SUSPENDED, 'suspended', $reason);
        }, $notify);
    }

    public function reinstate(User $staff, string $id, bool $notify = true): Provider
    {
        return $this->decide($staff, $id, 'reinstated', function (Provider $p) use ($staff) {
            abort_unless($p->status === Provider::SUSPENDED, 422, 'Only a suspended provider can be reinstated.');

            return $this->move($p, $staff, Provider::APPROVED, 'reinstated', null);
        }, $notify);
    }

    // ---- Shared ---------------------------------------------------------------------------------

    /** @param  callable(Provider): Provider  $step */
    private function decide(User $staff, string $id, string $event, callable $step, bool $notify = true): Provider
    {
        $provider = DB::transaction(function () use ($id, $step) {
            $provider = Provider::whereKey($id)->lockForUpdate()->first();
            abort_if($provider === null, 404);

            return $step($provider);
        });
        if ($notify) {
            $this->notify($provider, $event);
        }

        return $provider;
    }

    private function move(Provider $provider, ?User $actor, string $to, string $event, ?string $reason): Provider
    {
        $from = $provider->status;
        $staffDecision = in_array($event, ['approved', 'refused', 'suspended', 'reinstated'], true);
        $provider->forceFill([
            'status' => $to,
            'reason' => $reason,
            'decided_by' => $staffDecision ? $actor?->id : $provider->decided_by,
            'decided_at' => $staffDecision ? now() : $provider->decided_at,
        ])->save();
        $this->log($provider, $actor, $event, $from, $to, $reason);
        if ($to === Provider::WITHDRAWN) {
            // M8.4 (V12): submissions go back to draft and published versions are unpublished.
            app(CourseReview::class)->providerWithdrawn($provider, $actor);
        }
        if (in_array($to, [Provider::WITHDRAWN, Provider::SUSPENDED], true) && ! $provider->isTrainer()) {
            app(Cohorts::class)->closeForProvider($provider, $actor); // M8.9 (S15)
        }
        // M8.10 (N4): its learners are told their courses are paused, or back. A course suspended on its own stays paused.
        if ($to === Provider::SUSPENDED || ($from === Provider::SUSPENDED && $to === Provider::APPROVED)) {
            foreach (LearningCourse::where('provider_id', $provider->id)->where('status', LearningCourse::ACTIVE)->get() as $course) {
                $to === Provider::SUSPENDED ? app(LearnerNotices::class)->paused($course) : app(LearnerNotices::class)->resumed($course);
            }
        }
        $this->audit->record("learning.provider.{$event}", $actor, $provider, ['status' => $from], ['status' => $to], array_filter([
            'reason' => $reason, 'organisation_id' => $provider->organisation_id, 'kind' => $provider->isTrainer() ? 'trainer' : 'organisation',
        ]));

        return $provider;
    }

    /** @param  array{public_name?: string, about?: ?string}  $data */
    private function applyDetails(Provider $provider, User $actor, array $data): Provider
    {
        $before = $provider->only(array_keys($data));
        $provider->fill($data);
        if (! $provider->isDirty()) {
            return $provider;
        }
        $provider->save();
        $this->log($provider, $actor, 'updated', $provider->status, $provider->status);
        $this->audit->record('learning.provider.updated', $actor, $provider, $before, $provider->only(array_keys($data)), ['organisation_id' => $provider->organisation_id]);

        return $provider;
    }

    private function notEditable(Provider $provider): string
    {
        return match ($provider->status) {
            Provider::SUSPENDED => 'Your provider record is suspended by YTP.',
            Provider::REFUSED => 'This request was refused. Send a new request instead.',
            default => 'This provider record is withdrawn.',
        };
    }

    private function log(Provider $provider, ?User $actor, string $event, ?string $from, ?string $to, ?string $reason = null): void
    {
        Event::create(['learning_provider_id' => $provider->id, 'actor_id' => $actor?->id, 'event' => $event, 'from_status' => $from, 'to_status' => $to, 'reason' => $reason]);
    }

    /** Tells the organisation's owners and learning managers, or the trainer, about a staff decision. */
    private function notify(Provider $provider, string $event): void
    {
        [$subject, $line] = match ($event) {
            'reinstated' => ['Your learning provider record is active again', 'YTP reinstated "'.$provider->public_name.'" as a learning provider.'],
            'approved' => ['You are now a learning provider on YTP', 'YTP approved "'.$provider->public_name.'" as a learning provider. Courses come in a later update.'],
            'refused' => ['Your learning provider request was not approved', 'YTP did not approve "'.$provider->public_name.'" as a learning provider. Reason: '.$provider->reason],
            'suspended' => ['Your learning provider record is suspended', 'YTP suspended "'.$provider->public_name.'" as a learning provider. Reason: '.$provider->reason],
            default => [null, null],
        };
        if ($subject === null) {
            return;
        }
        if ($provider->organisation_id !== null) {
            Notification::send($this->keys->contacts($provider->organisation_id), new OpportunityNotice(
                'learning_provider_'.$event, 'employer', $subject, [$line], "/app/employer/organisations/{$provider->organisation_id}/learning",
            ));
        } elseif ($provider->user !== null) {
            // M8.10 (N1, N4): trainers get it in their learning notification list as well as by email.
            Notification::send($provider->user, new OpportunityNotice('learning_provider_'.$event, 'learning', $subject, [$line], '/app/partner'));
        }
    }
}
