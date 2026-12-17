<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Learning\Models\LearningCohort as Cohort;
use App\Modules\Learning\Models\LearningCohortEnrolment as CohortEnrolment;
use App\Modules\Learning\Models\LearningCohortEvent as Event;
use App\Modules\Learning\Models\LearningCohortInvitation as Invitation;
use App\Modules\Learning\Models\LearningCohortMember as Member;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningEnrolmentEvent as EnrolmentEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M8.9 cohorts, the learner's side (M8_9_PLAN §4.2, D-258): invitations found by the account's verified email (S4),
 * joining by invitation or link (S5, S6), leaving (S7). Places are checked under the cohort's row lock. Anything
 * that isn't the caller's answers 404, and a declined invitation is never explained to the organisation (S10).
 */
class CohortJoining
{
    public function __construct(private readonly Catalogue $catalogue, private readonly Enrolments $enrolments, private readonly AuditLogger $audit) {}

    /** @return Collection<int, Invitation> S4: open invitations to the caller's verified email, in open cohorts */
    public function invitations(User $user): Collection
    {
        if ($user->email_verified_at === null) {
            return collect();
        }

        return Invitation::with(['cohort.organisation', 'cohort.courses'])
            ->where('email', mb_strtolower($user->email))->where('status', Invitation::SENT)->where('expires_at', '>', now())
            ->whereHas('cohort', fn ($q) => $q->where('status', Cohort::OPEN))
            ->whereDoesntHave('cohort.members', fn ($q) => $q->where('user_id', $user->id)->whereNull('left_at'))
            ->orderByDesc('sent_at')->get();
    }

    /** S6: accept an invitation; the cohort's courses are enrolled. */
    public function accept(User $user, string $invitationId): Member
    {
        return DB::transaction(function () use ($user, $invitationId) {
            $invitation = $this->ownInvitation($user, $invitationId);
            $cohort = Cohort::lockForUpdate()->findOrFail($invitation->cohort_id);
            $invitation = Invitation::lockForUpdate()->findOrFail($invitation->id);
            abort_unless($invitation->status === Invitation::SENT && $invitation->expires_at->isFuture(), 409, 'This invitation is no longer open.');
            $member = $this->join($user, $cohort, Member::INVITATION, $invitation->id);
            $invitation->forceFill(['status' => Invitation::JOINED, 'user_id' => $user->id])->save();

            return $member;
        });
    }

    /** S10: decline, with no reason asked or kept. */
    public function decline(User $user, string $invitationId): void
    {
        DB::transaction(function () use ($user, $invitationId) {
            $invitation = Invitation::lockForUpdate()->findOrFail($this->ownInvitation($user, $invitationId)->id);
            abort_unless($invitation->status === Invitation::SENT, 409, 'This invitation is no longer open.');
            $invitation->forceFill(['status' => Invitation::DECLINED])->save();
            Event::create(['cohort_id' => $invitation->cohort_id, 'actor_id' => null, 'event' => 'declined']);
        });
    }

    /** S5: the cohort behind a link, to show before joining; 404 for unknown or switched-off links. */
    public function byCode(string $code): Cohort
    {
        abort_unless(preg_match('/^[2-9A-HJ-NP-Za-km-z]{24}$/', $code) === 1, 404);
        $cohort = Cohort::with(['organisation', 'courses'])->where('link_code', $code)->where('link_enabled', true)->where('status', Cohort::OPEN)->first();
        abort_if($cohort === null, 404, "This cohort link doesn't work. Ask the organisation for a new one.");

        return $cohort;
    }

    /** S5: join by the cohort link. */
    public function joinByCode(User $user, string $code): Member
    {
        $id = $this->byCode($code)->id;

        return DB::transaction(function () use ($user, $id) {
            $cohort = Cohort::lockForUpdate()->findOrFail($id);
            abort_unless($cohort->link_enabled && $cohort->status === Cohort::OPEN, 404, "This cohort link doesn't work. Ask the organisation for a new one.");
            // An open invitation to this person's email is used up by joining.
            $member = $this->join($user, $cohort, Member::LINK, null);
            Invitation::where('cohort_id', $cohort->id)->where('email', mb_strtolower($user->email))->where('status', Invitation::SENT)
                ->update(['status' => Invitation::JOINED, 'user_id' => $user->id]);

            return $member;
        });
    }

    /** S7: leave; the enrolments the cohort made are withdrawn (progress kept); linked earlier ones stay. */
    public function leave(User $user, string $cohortId): void
    {
        DB::transaction(function () use ($user, $cohortId) {
            Cohort::lockForUpdate()->find($cohortId);
            $member = Member::where('cohort_id', $cohortId)->where('user_id', $user->id)->whereNull('left_at')->lockForUpdate()->first();
            abort_if($member === null, 404);
            $member->forceFill(['left_at' => now()])->save();
            $made = CohortEnrolment::where('member_id', $member->id)->where('made_by_cohort', true)->pluck('enrolment_id');
            Enrolment::whereIn('id', $made)->where('status', Enrolment::ACTIVE)->lockForUpdate()->get()->each(function (Enrolment $e) {
                $e->forceFill(['status' => Enrolment::WITHDRAWN, 'withdrawn_at' => now()])->save();
                EnrolmentEvent::create(['enrolment_id' => $e->id, 'event' => 'withdrawn']);
            });
            Event::create(['cohort_id' => $cohortId, 'actor_id' => $user->id, 'event' => 'left']);
        });
    }

    /** @return Collection<int, Member> the caller's current cohorts */
    public function mine(User $user): Collection
    {
        return Member::with(['cohort.organisation', 'cohort.courses'])->where('user_id', $user->id)->whereNull('left_at')
            ->whereHas('cohort', fn ($q) => $q->where('status', '<>', Cohort::ARCHIVED))->orderByDesc('joined_at')->get();
    }

    /** S9: what the learner is told before joining. */
    public static function shared(Cohort $cohort): array
    {
        $org = $cohort->organisation->name;
        $lines = ["{$org} will see your first name and your progress in these courses."];
        if ($cohort->sponsored()) {
            $lines[] = "This cohort is supported by {$cohort->sponsorName()}. They see only totals, never your name.";
        }

        return $lines;
    }

    /** The cohort locked by the caller: join, or come back after leaving; then enrol the cohort's courses (S6). */
    private function join(User $user, Cohort $cohort, string $through, ?string $invitationId): Member
    {
        abort_unless($cohort->status === Cohort::OPEN, 409, 'This cohort is no longer taking learners.');
        abort_if($cohort->ends_on !== null && $cohort->ends_on->copy()->endOfDay()->isPast(), 409, 'This cohort has ended.');
        $member = Member::where('cohort_id', $cohort->id)->where('user_id', $user->id)->lockForUpdate()->first();
        if ($member !== null && $member->left_at === null) {
            return $member;
        }
        $joined = Member::where('cohort_id', $cohort->id)->whereNull('left_at')->count();
        abort_if($joined >= $cohort->places, 409, 'This cohort is full.');
        if ($member === null) {
            $member = Member::create([
                'cohort_id' => $cohort->id, 'user_id' => $user->id, 'through' => $through, 'invitation_id' => $invitationId, 'joined_at' => now(),
            ]);
        } else {
            $member->forceFill(['left_at' => null])->save();
        }

        $ends = $cohort->ends_on === null ? null : Carbon::parse($cohort->ends_on->toDateString().' 23:59:59', 'Africa/Lusaka')->utc();
        foreach ($cohort->courses as $course) {
            $version = $this->catalogue->listed()->where('learning_courses.id', $course->id)->first();
            if ($version === null) {
                continue; // a course no longer published is skipped
            }
            DB::table('learning_courses')->where('id', $course->id)->lockForUpdate()->first();
            [$enrolment, $made] = $this->enrolment($user, $cohort, $version->id, $course->id, $ends);
            CohortEnrolment::query()->insertOrIgnore([[
                'id' => (string) Str::uuid(), 'member_id' => $member->id, 'enrolment_id' => $enrolment->id,
                'made_by_cohort' => $made, 'created_at' => now(),
            ]]);
        }
        Event::create(['cohort_id' => $cohort->id, 'actor_id' => $user->id, 'event' => 'joined']);
        $this->audit->record('learning.cohort.joined', $user, $cohort, null, null, [
            'organisation_id' => $cohort->organisation_id, 'cohort_id' => $cohort->id, 'through' => $through,
        ]);

        return $member;
    }

    /**
     * S6: the learner's enrolment in one course: a current one is kept and linked; one left on the same version comes
     * back (A8); otherwise a new one with the cohort's source, agreement and end date.
     *
     * @return array{0: Enrolment, 1: bool} the enrolment and whether the cohort made it
     */
    private function enrolment(User $user, Cohort $cohort, string $versionId, string $courseId, ?Carbon $ends): array
    {
        $current = Enrolment::where('user_id', $user->id)->where('course_id', $courseId)->whereIn('status', Enrolment::CURRENT)->first();
        if ($current !== null) {
            return [$current, false];
        }
        $left = Enrolment::where('user_id', $user->id)->where('version_id', $versionId)->where('status', Enrolment::WITHDRAWN)->latest('withdrawn_at')->first();
        if ($left !== null) {
            $left->forceFill(['status' => Enrolment::ACTIVE, 'withdrawn_at' => null, 'last_activity_at' => now()])->save();
            EnrolmentEvent::create(['enrolment_id' => $left->id, 'event' => 'rejoined']);
            $this->enrolments->settle($left);
            $madeBefore = CohortEnrolment::where('enrolment_id', $left->id)->where('made_by_cohort', true)
                ->whereIn('member_id', Member::where('cohort_id', $cohort->id)->select('id'))->exists();

            return [$left, $madeBefore];
        }
        $enrolment = Enrolment::create([
            'user_id' => $user->id, 'course_id' => $courseId, 'version_id' => $versionId,
            'source' => $cohort->partner_agreement_id === null ? 'cohort' : 'sponsored', 'partner_agreement_id' => $cohort->partner_agreement_id,
            'status' => Enrolment::ACTIVE, 'enrolled_at' => now(), 'last_activity_at' => now(), 'access_ends_at' => $ends,
        ]);
        EnrolmentEvent::create(['enrolment_id' => $enrolment->id, 'event' => 'enrolled']);

        return [$enrolment, true];
    }

    private function ownInvitation(User $user, string $id): Invitation
    {
        $invitation = $user->email_verified_at === null ? null
            : Invitation::where('email', mb_strtolower($user->email))->find($id);
        abort_if($invitation === null, 404);

        return $invitation;
    }
}
