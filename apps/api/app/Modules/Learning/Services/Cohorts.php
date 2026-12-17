<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Entitlements\Services\Sponsors;
use App\Modules\Learning\Models\LearningCohort as Cohort;
use App\Modules\Learning\Models\LearningCohortEvent as Event;
use App\Modules\Learning\Models\LearningCohortInvitation as Invitation;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningProvider as Provider;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * M8.9 cohorts, the organisation's side (M8_9_PLAN §4.2, D-258). Every move needs the member's `learning.manager` key
 * (S1), happens under the cohort's row lock, writes a cohort event and an audit entry. Cohorts of other
 * organisations answer 404.
 */
class Cohorts
{
    public function __construct(private readonly LearningKeys $keys, private readonly AuditLogger $audit) {}

    /** S1: the caller's membership, holding `learning.manager`. */
    public function manager(User $user, string $organisationId): OrganisationMember
    {
        $member = $this->keys->member($user, $organisationId);
        abort_unless($this->keys->has($member, LearningKeys::MANAGER), 403, 'You need the "Learning manager" permission in this organisation.');

        return $member;
    }

    /** S13: managers and reporters read counts. */
    public function reader(User $user, string $organisationId): OrganisationMember
    {
        $member = $this->keys->member($user, $organisationId);
        abort_unless($this->keys->has($member, LearningKeys::MANAGER) || $this->keys->has($member, LearningKeys::REPORTING), 403,
            'You need the "Learning manager" or "Learning reports" permission in this organisation.');

        return $member;
    }

    /** @return Collection<int, Cohort> */
    public function list(OrganisationMember $member): Collection
    {
        return Cohort::query()->withCount(['members as joined_count' => fn ($q) => $q->whereNull('left_at')])
            ->where('organisation_id', $member->organisation_id)
            ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'draft' THEN 1 WHEN 'closed' THEN 2 ELSE 3 END")
            ->orderByDesc('created_at')->get();
    }

    public function find(OrganisationMember $member, string $id): Cohort
    {
        $cohort = Cohort::with(['courses'])->where('organisation_id', $member->organisation_id)->find($id);
        abort_if($cohort === null, 404);

        return $cohort;
    }

    /** The organisation's approved provider record, or 409 with the reason. */
    public function provider(OrganisationMember $member): Provider
    {
        $provider = Provider::where('organisation_id', $member->organisation_id)->first();
        abort_if($provider === null || $provider->status !== Provider::APPROVED, 409, 'Cohorts need the organisation to be an approved learning provider.');

        return $provider;
    }

    /**
     * S2: the provider's courses that can go in a cohort: those with a published version.
     *
     * @return Collection<int, array{id: string, title: string, access: string}>
     */
    public function courseOptions(OrganisationMember $member): Collection
    {
        $provider = Provider::where('organisation_id', $member->organisation_id)->first();
        if ($provider === null) {
            return collect();
        }

        return Version::query()->select('learning_course_versions.*')->join('learning_courses', 'learning_courses.id', '=', 'learning_course_versions.course_id')
            ->where('learning_courses.provider_id', $provider->id)->where('learning_courses.status', Course::ACTIVE)
            ->where('learning_course_versions.status', Version::PUBLISHED)->orderBy('learning_course_versions.title')->get()
            ->map(fn (Version $v) => ['id' => $v->course_id, 'title' => $v->title, 'access' => $v->access]);
    }

    /**
     * S8: agreements this organisation's cohorts may name: partner names only, never the terms.
     *
     * @return Collection<int, array{id: string, partner_name: string, ends_at: string}>
     */
    public function agreementOptions(OrganisationMember $member): Collection
    {
        return app(Sponsors::class)->covering($member->organisation_id);
    }

    /** @param array{name: string, note?: ?string, places: int, starts_on: string, ends_on?: ?string, course_ids: list<string>, agreement_id?: ?string} $data */
    public function create(OrganisationMember $member, array $data): Cohort
    {
        return DB::transaction(function () use ($member, $data) {
            $provider = $this->provider($member);
            $cohort = Cohort::create([
                'organisation_id' => $member->organisation_id, 'provider_id' => $provider->id, 'name' => trim($data['name']),
                'note' => $this->note($data['note'] ?? null), 'places' => $data['places'], 'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'] ?? null, 'partner_agreement_id' => $this->agreement($member, $data['agreement_id'] ?? null),
                'status' => Cohort::DRAFT, 'created_by' => $member->user_id,
            ]);
            $this->setCourses($cohort, $data['course_ids']);
            $this->event($cohort, $member->user, 'created');
            $this->audit->record('learning.cohort.created', $member->user, $cohort, null, ['name' => $cohort->name, 'places' => $cohort->places], [
                'organisation_id' => $cohort->organisation_id, 'cohort_id' => $cohort->id, 'sponsored' => $cohort->sponsored(),
            ]);

            return $cohort->fresh(['courses']);
        });
    }

    /**
     * S2: name, note and places while draft or open; dates and the agreement while draft; courses while draft or open.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(OrganisationMember $member, string $id, array $data): Cohort
    {
        return $this->locked($member, $id, function (Cohort $cohort) use ($member, $data) {
            abort_unless(in_array($cohort->status, [Cohort::DRAFT, Cohort::OPEN], true), 409, 'A closed cohort no longer changes.');
            $before = $cohort->only(['name', 'note', 'places', 'starts_on', 'ends_on', 'partner_agreement_id']);
            $changes = [];
            foreach (['name', 'places'] as $field) {
                if (array_key_exists($field, $data)) {
                    $changes[$field] = $field === 'name' ? trim($data[$field]) : $data[$field];
                }
            }
            if (array_key_exists('note', $data)) {
                $changes['note'] = $this->note($data['note']);
            }
            foreach (['starts_on', 'ends_on'] as $field) {
                if (array_key_exists($field, $data)) {
                    abort_unless($cohort->status === Cohort::DRAFT, 409, 'The dates are set before the cohort opens.');
                    $changes[$field] = $data[$field];
                }
            }
            if (array_key_exists('agreement_id', $data)) {
                abort_unless($cohort->status === Cohort::DRAFT, 409, 'The sponsoring agreement is chosen while the cohort is a draft.');
                $changes['partner_agreement_id'] = $this->agreement($member, $data['agreement_id']);
            }
            if (isset($changes['places'])) {
                $joined = $cohort->members()->whereNull('left_at')->count();
                if ($changes['places'] < $joined) {
                    throw ValidationException::withMessages(['places' => "Places can't be fewer than the {$joined} learners who joined."]);
                }
            }
            $cohort->forceFill($changes)->save();
            if (array_key_exists('course_ids', $data)) {
                $this->setCourses($cohort, $data['course_ids']);
                $this->event($cohort, $member->user, 'courses_changed');
            }
            if (array_key_exists('partner_agreement_id', $changes) && $changes['partner_agreement_id'] !== $before['partner_agreement_id']) {
                $this->event($cohort, $member->user, $changes['partner_agreement_id'] === null ? 'agreement_removed' : 'agreement_linked');
            }
            $this->event($cohort, $member->user, 'edited');
            $this->audit->record('learning.cohort.edited', $member->user, $cohort, $before, $cohort->only(array_keys($before)), [
                'organisation_id' => $cohort->organisation_id, 'cohort_id' => $cohort->id,
            ]);

            return $cohort;
        });
    }

    /** S2: draft → open. */
    public function open(OrganisationMember $member, string $id): Cohort
    {
        return $this->locked($member, $id, function (Cohort $cohort) use ($member) {
            abort_unless($cohort->status === Cohort::DRAFT, 409, 'Only a draft cohort can be opened.');
            $this->provider($member);
            abort_if($cohort->ends_on !== null && $cohort->ends_on->endOfDay()->isPast(), 409, 'This cohort has already ended. Change its dates first.');
            $open = Cohort::where('organisation_id', $cohort->organisation_id)->where('status', Cohort::OPEN)->count();
            abort_if($open >= Cohort::MAX_OPEN, 409, 'An organisation can have at most '.Cohort::MAX_OPEN.' open cohorts. Close one first.');
            if ($cohort->partner_agreement_id !== null && $this->agreementOptions($member)->firstWhere('id', $cohort->partner_agreement_id) === null) {
                abort(409, 'The sponsoring agreement no longer covers this organisation. Choose another or remove it.');
            }

            return $this->move($cohort, $member->user, Cohort::OPEN, ['opened_at' => now()]);
        });
    }

    /** S2: open → closed. No one new joins; learning goes on. Open invitations end and the link stops. */
    public function close(OrganisationMember $member, string $id): Cohort
    {
        return $this->locked($member, $id, function (Cohort $cohort) use ($member) {
            abort_unless($cohort->status === Cohort::OPEN, 409, 'Only an open cohort can be closed.');

            return $this->closeLocked($cohort, $member->user);
        });
    }

    /** S2: closed or draft → archived. */
    public function archive(OrganisationMember $member, string $id): Cohort
    {
        return $this->locked($member, $id, function (Cohort $cohort) use ($member) {
            abort_unless(in_array($cohort->status, [Cohort::DRAFT, Cohort::CLOSED], true), 409, 'Close the cohort before archiving it.');

            return $this->move($cohort, $member->user, Cohort::ARCHIVED, ['archived_at' => now()]);
        });
    }

    /** S5: turn the cohort link on, off, or replace its code. */
    public function link(OrganisationMember $member, string $id, string $action): Cohort
    {
        return $this->locked($member, $id, function (Cohort $cohort) use ($member, $action) {
            abort_unless($cohort->status === Cohort::OPEN, 409, 'The cohort link works only while the cohort is open.');
            $fill = match ($action) {
                'on' => ['link_enabled' => true, 'link_code' => $cohort->link_code ?? $this->code()],
                'off' => ['link_enabled' => false],
                default => ['link_enabled' => true, 'link_code' => $this->code()],
            };
            $cohort->forceFill($fill)->save();
            $event = ['on' => 'link_on', 'off' => 'link_off'][$action] ?? 'link_replaced';
            $this->event($cohort, $member->user, $event);
            $this->audit->record("learning.cohort.{$event}", $member->user, $cohort, null, null, ['organisation_id' => $cohort->organisation_id, 'cohort_id' => $cohort->id]);

            return $cohort;
        });
    }

    /**
     * S4: invite by email. The answer is the same whether or not an account exists: the count of addresses taken.
     * Addresses already invited and still open are skipped (the manager's own list shows them).
     *
     * @param  list<string>  $emails
     */
    public function invite(OrganisationMember $member, string $id, array $emails): int
    {
        $emails = array_values(array_unique(array_map(fn ($e) => mb_strtolower(trim($e)), $emails)));
        [$cohort, $sent] = $this->locked($member, $id, function (Cohort $cohort) use ($member, $emails) {
            abort_unless($cohort->status === Cohort::OPEN, 409, 'Open the cohort before inviting learners.');
            $this->expire($cohort);
            $open = $cohort->invitations()->where('status', Invitation::SENT)->whereIn('email', $emails)->pluck('email')->all();
            $new = array_values(array_diff($emails, $open));
            if ($cohort->invitations()->count() + count($new) > Invitation::MAX_PER_COHORT) {
                throw ValidationException::withMessages(['emails' => 'A cohort can have at most '.Invitation::MAX_PER_COHORT.' invitations.']);
            }
            foreach ($new as $email) {
                Invitation::create([
                    'cohort_id' => $cohort->id, 'email' => $email, 'status' => Invitation::SENT, 'sent_by' => $member->user_id,
                    'sent_at' => now(), 'expires_at' => $this->invitationEnds($cohort),
                ]);
            }
            if ($new !== []) {
                Event::create(['cohort_id' => $cohort->id, 'actor_id' => $member->user_id, 'event' => 'invited', 'count' => count($new)]);
                $this->audit->record('learning.cohort.invited', $member->user, $cohort, null, null, [
                    'organisation_id' => $cohort->organisation_id, 'cohort_id' => $cohort->id, 'count' => count($new),
                ]);
            }

            return [$cohort, $new];
        });

        // S11: existing, active accounts with that address hear about it, in the app and by email.
        if ($sent !== []) {
            $users = User::query()->whereIn(DB::raw('lower(email)'), $sent)->where('status', User::STATUS_ACTIVE)->whereNotNull('email_verified_at')->get();
            $org = $cohort->organisation()->value('name');
            $lines = ["{$org} invites you to join \"{$cohort->name}\", a group of learners on YTP's Learning Centre.",
                'Open My learning to see the courses and what is shared, then accept or decline. The invitation is open for '.Invitation::VALID_DAYS.' days.'];
            Notification::send($users, new OpportunityNotice('learning_cohort_invited', 'learning', "{$org} invites you to a learning cohort", $lines, '/app/learning/my'));
        }

        return count($sent);
    }

    /** S4: cancel an invitation that is still open. */
    public function cancelInvitation(OrganisationMember $member, string $id, string $invitationId): void
    {
        $this->locked($member, $id, function (Cohort $cohort) use ($member, $invitationId) {
            $invitation = $cohort->invitations()->whereKey($invitationId)->first();
            abort_if($invitation === null, 404);
            abort_unless($invitation->status === Invitation::SENT, 409, 'This invitation is no longer open.');
            $invitation->forceFill(['status' => Invitation::CANCELLED])->save();
            $this->event($cohort, $member->user, 'invitation_cancelled');

            return $cohort;
        });
    }

    /**
     * S10: the invitations as the organisation sees them.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function invitations(Cohort $cohort): Collection
    {
        $this->expire($cohort);

        return $cohort->invitations()->orderByDesc('sent_at')->get()->map(fn (Invitation $i) => [
            'id' => $i->id, 'email' => $i->email, 'status' => $i->shownStatus(), 'sent_at' => $i->sent_at->toIso8601ZuluString(),
            'expires_at' => $i->status === Invitation::SENT ? $i->expires_at->toIso8601ZuluString() : null,
        ]);
    }

    /**
     * R14, S10: who joined: first names and progress in the cohort's courses, nothing else.
     *
     * @return list<array<string, mixed>>
     */
    public function members(Cohort $cohort): array
    {
        $courseIds = $cohort->courses->pluck('id')->all();

        return $cohort->members()->with(['user', 'enrolments.version'])->orderBy('joined_at')->get()->map(fn ($m) => [
            'first_name' => $m->user?->first_name, 'joined_on' => $m->joined_at->toDateString(), 'left' => $m->left_at !== null,
            'courses' => $m->enrolments->filter(fn ($e) => in_array($e->course_id, $courseIds, true))->map(fn ($e) => [
                'course_id' => $e->course_id, 'title' => $e->version->title, 'status' => $e->status,
                'percent' => app(Enrolments::class)->progress($e)['percent'],
            ])->values()->all(),
        ])->all();
    }

    /** S15: a withdrawn or suspended provider's open cohorts close. */
    public function closeForProvider(Provider $provider, ?User $actor): void
    {
        Cohort::where('provider_id', $provider->id)->where('status', Cohort::OPEN)->lockForUpdate()->get()
            ->each(fn (Cohort $cohort) => $this->closeLocked($cohort, $actor));
    }

    /** The daily sweep: invitations past their date end; S14: ended invitations lose their email after 90 days. */
    public function sweepInvitations(): int
    {
        $expired = Invitation::where('status', Invitation::SENT)->where('expires_at', '<=', now())->update(['status' => Invitation::EXPIRED]);
        $cleared = Invitation::where('status', '<>', Invitation::SENT)->whereNotNull('email')
            ->where('decided_at', '<=', now()->subDays(Invitation::KEEP_EMAIL_DAYS))->update(['email' => null]);

        return $expired + $cleared;
    }

    /** The cohort's open invitations past their date end now (cheap, done before reads and writes). */
    public function expire(Cohort $cohort): void
    {
        $cohort->invitations()->where('status', Invitation::SENT)->where('expires_at', '<=', now())->update(['status' => Invitation::EXPIRED]);
    }

    /** S4: 30 days, or the cohort's end, whichever is first. */
    private function invitationEnds(Cohort $cohort): \DateTimeInterface
    {
        $ends = now()->addDays(Invitation::VALID_DAYS);
        if ($cohort->ends_on !== null) {
            $cohortEnd = $cohort->ends_on->copy()->endOfDay();
            if ($cohortEnd->lessThan($ends)) {
                return $cohortEnd;
            }
        }

        return $ends;
    }

    private function closeLocked(Cohort $cohort, ?User $actor): Cohort
    {
        $cohort->invitations()->where('status', Invitation::SENT)->update(['status' => Invitation::EXPIRED]);

        return $this->move($cohort, $actor, Cohort::CLOSED, ['closed_at' => now(), 'link_enabled' => false]);
    }

    /** @param list<string> $courseIds S2: 1 to 10 of the provider's courses with a published version */
    private function setCourses(Cohort $cohort, array $courseIds): void
    {
        $courseIds = array_values(array_unique($courseIds));
        if (count($courseIds) < 1 || count($courseIds) > Cohort::MAX_COURSES) {
            throw ValidationException::withMessages(['course_ids' => 'Choose 1 to '.Cohort::MAX_COURSES.' courses.']);
        }
        $published = Version::query()->join('learning_courses', 'learning_courses.id', '=', 'learning_course_versions.course_id')
            ->where('learning_courses.provider_id', $cohort->provider_id)->where('learning_courses.status', Course::ACTIVE)
            ->where('learning_course_versions.status', Version::PUBLISHED)->whereIn('learning_courses.id', $courseIds)->pluck('learning_courses.id')->all();
        if (count($published) !== count($courseIds)) {
            throw ValidationException::withMessages(['course_ids' => 'Choose only your own published courses.']);
        }
        DB::table('learning_cohort_courses')->where('cohort_id', $cohort->id)->whereNotIn('course_id', $courseIds)->delete();
        foreach ($courseIds as $i => $courseId) {
            DB::table('learning_cohort_courses')->where('cohort_id', $cohort->id)->where('course_id', $courseId)->update(['position' => $i + 1]);
        }
        $have = DB::table('learning_cohort_courses')->where('cohort_id', $cohort->id)->pluck('course_id')->all();
        foreach ($courseIds as $i => $courseId) {
            if (! in_array($courseId, $have, true)) {
                DB::table('learning_cohort_courses')->insert(['id' => (string) Str::uuid(), 'cohort_id' => $cohort->id, 'course_id' => $courseId, 'position' => $i + 1]);
            }
        }
        $cohort->unsetRelation('courses');
    }

    /** S8: an agreement the organisation may name, or null. */
    private function agreement(OrganisationMember $member, ?string $agreementId): ?string
    {
        if ($agreementId === null) {
            return null;
        }
        if ($this->agreementOptions($member)->firstWhere('id', $agreementId) === null) {
            throw ValidationException::withMessages(['agreement_id' => 'Choose an agreement that covers this organisation.']);
        }

        return $agreementId;
    }

    private function note(?string $note): ?string
    {
        $note = $note === null ? null : trim($note);

        return $note === '' ? null : $note;
    }

    private function code(): string
    {
        $alphabet = Cohort::CODE_ALPHABET;
        $code = '';
        for ($i = 0; $i < Cohort::CODE_LENGTH; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    /** @param array<string, mixed> $extra */
    private function move(Cohort $cohort, ?User $actor, string $to, array $extra): Cohort
    {
        $from = $cohort->status;
        $cohort->forceFill(['status' => $to] + $extra)->save();
        $event = [Cohort::OPEN => 'opened', Cohort::CLOSED => 'closed', Cohort::ARCHIVED => 'archived'][$to];
        $this->event($cohort, $actor, $event);
        $this->audit->record("learning.cohort.{$event}", $actor, $cohort, ['status' => $from], ['status' => $to], [
            'organisation_id' => $cohort->organisation_id, 'cohort_id' => $cohort->id,
        ]);

        return $cohort;
    }

    /**
     * @template T
     *
     * @param  callable(Cohort): T  $step
     * @return T
     */
    private function locked(OrganisationMember $member, string $id, callable $step): mixed
    {
        return DB::transaction(function () use ($member, $id, $step) {
            $cohort = Cohort::where('organisation_id', $member->organisation_id)->lockForUpdate()->find($id);
            abort_if($cohort === null, 404);

            return $step($cohort);
        });
    }

    private function event(Cohort $cohort, ?User $actor, string $event): void
    {
        Event::create(['cohort_id' => $cohort->id, 'actor_id' => $actor?->id, 'event' => $event]);
    }
}
