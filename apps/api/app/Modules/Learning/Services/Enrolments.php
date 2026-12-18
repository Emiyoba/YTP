<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningEnrolmentEvent as Event;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningItemCompletion as Completion;
use App\Modules\Learning\Models\LearningProvider as Provider;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Enrolment, learning and progress (M8.6, D-243). Every course is free (R9, R16). Learners take the version published
 * when they enrolled (A3); completion comes only from their own marks on required items (A4 to A6, R10). Someone
 * else's enrolment always answers 404.
 */
class Enrolments
{
    public const FULL = 'full';

    public const PAUSED = 'paused';

    public const ENDED = 'ended';

    public const LEFT = 'left';

    public function __construct(private readonly Catalogue $catalogue) {}

    /** A1, A2, A8: enrol in a listed open course; a second tap returns the same place. */
    public function enrol(User $user, string $slug): Enrolment
    {
        try {
            return DB::transaction(function () use ($user, $slug) {
                $version = $this->catalogue->listed()->where('learning_courses.slug', $slug)->first();
                abort_if($version === null, 404, "This course isn't available on YTP at the moment.");
                abort_unless($version->access === 'open', 409, 'This course takes learners only through an organisation\'s cohort.');
                Course::whereKey($version->course_id)->lockForUpdate()->first();

                $current = Enrolment::where('user_id', $user->id)->where('course_id', $version->course_id)->whereIn('status', Enrolment::CURRENT)->first();
                if ($current !== null) {
                    return $current;
                }
                // A8: coming back to the same version brings back the earlier place and its marks.
                $left = Enrolment::where('user_id', $user->id)->where('version_id', $version->id)->where('status', Enrolment::WITHDRAWN)->latest('withdrawn_at')->first();
                if ($left !== null) {
                    $left->forceFill(['status' => Enrolment::ACTIVE, 'withdrawn_at' => null, 'last_activity_at' => now()])->save();
                    $this->event($left, 'rejoined');

                    return $this->settle($left);
                }
                $enrolment = Enrolment::create([
                    'user_id' => $user->id, 'course_id' => $version->course_id, 'version_id' => $version->id, 'source' => 'open',
                    'status' => Enrolment::ACTIVE, 'enrolled_at' => now(), 'last_activity_at' => now(),
                ]);
                $this->event($enrolment, 'enrolled');
                app(LearnerNotices::class)->enrolled($enrolment); // M8.10 (N4): the list only

                return $enrolment;
            });
        } catch (UniqueConstraintViolationException) {
            // A2: a simultaneous tap won; return its enrolment.
            return Enrolment::where('user_id', $user->id)->whereHas('course', fn ($q) => $q->where('slug', $slug))->whereIn('status', Enrolment::CURRENT)->firstOrFail();
        }
    }

    /** The learner's own enrolment, or 404. */
    public function own(User $user, string $id): Enrolment
    {
        $enrolment = Enrolment::with(['course.provider', 'version'])->where('user_id', $user->id)->find($id);
        abort_if($enrolment === null, 404);

        return $enrolment;
    }

    /** @return Collection<int, Enrolment> A13: My learning, newest activity first */
    public function mine(User $user): Collection
    {
        return Enrolment::with(['course.provider', 'version'])->where('user_id', $user->id)
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'completed' THEN 1 ELSE 2 END")
            ->orderByDesc('last_activity_at')->orderByDesc('enrolled_at')->get();
    }

    /** The learner's current enrolment in this course, if any (for the course page). */
    public function current(User $user, string $courseId): ?Enrolment
    {
        return Enrolment::where('user_id', $user->id)->where('course_id', $courseId)->whereIn('status', Enrolment::CURRENT)->first();
    }

    /** A9, A10: whether the learner can open the content now. */
    public function access(Enrolment $enrolment): string
    {
        if ($enrolment->status === Enrolment::WITHDRAWN) {
            return self::LEFT;
        }
        if ($enrolment->status === Enrolment::EXPIRED || ($enrolment->access_ends_at !== null && $enrolment->access_ends_at->isPast())) {
            return self::ENDED;
        }
        $course = $enrolment->course;
        if ($course->status === 'suspended' || $course->provider->status === Provider::SUSPENDED) {
            return self::PAUSED;
        }

        return self::FULL;
    }

    /** A4, A6: mark an item done; repeated or simultaneous marks record one completion. */
    public function complete(User $user, string $id, string $itemId): Enrolment
    {
        return DB::transaction(function () use ($user, $id, $itemId) {
            $enrolment = $this->locked($user, $id);
            $this->notQuiz($this->item($enrolment, $itemId));
            if ($enrolment->status === Enrolment::COMPLETED && Completion::where('enrolment_id', $enrolment->id)->where('item_id', $itemId)->exists()) {
                return $enrolment;
            }
            abort_unless($enrolment->status === Enrolment::ACTIVE, 409, $this->closedMessage($enrolment));
            Completion::query()->insertOrIgnore([
                'id' => (string) Str::uuid(), 'enrolment_id' => $enrolment->id, 'item_id' => $itemId, 'completed_at' => now(),
            ]);
            $enrolment->forceFill(['last_activity_at' => now()])->save();

            return $this->settle($enrolment);
        });
    }

    /** A5: undo a mark while the enrolment is active. */
    public function undo(User $user, string $id, string $itemId): Enrolment
    {
        return DB::transaction(function () use ($user, $id, $itemId) {
            $enrolment = $this->locked($user, $id);
            $this->notQuiz($this->item($enrolment, $itemId));
            abort_unless($enrolment->status === Enrolment::ACTIVE, 409, $enrolment->status === Enrolment::COMPLETED
                ? 'This course is finished, so its items stay done.' : $this->closedMessage($enrolment));
            Completion::where('enrolment_id', $enrolment->id)->where('item_id', $itemId)->delete();
            $enrolment->forceFill(['last_activity_at' => now()])->save();

            return $enrolment;
        });
    }

    /** A8: leave the course; progress is kept for a return to the same version. */
    public function withdraw(User $user, string $id): Enrolment
    {
        return DB::transaction(function () use ($user, $id) {
            $enrolment = $this->locked($user, $id, needsAccess: false); // a paused or ending course can still be left
            abort_unless($enrolment->status === Enrolment::ACTIVE, 409, $enrolment->status === Enrolment::COMPLETED
                ? 'This course is finished; there is nothing to leave.' : 'You have already left this course.');
            $enrolment->forceFill(['status' => Enrolment::WITHDRAWN, 'withdrawn_at' => now()])->save();
            $this->event($enrolment, 'withdrawn');

            return $enrolment;
        });
    }

    /** @return array{done: int, required: int, percent: int, done_ids: list<string>} A6 */
    public function progress(Enrolment $enrolment): array
    {
        $required = $this->items($enrolment->version_id)->where('required', true);
        $doneIds = Completion::where('enrolment_id', $enrolment->id)->pluck('item_id')->all();
        $done = $required->whereIn('id', $doneIds)->count();

        return [
            'done' => $done, 'required' => $required->count(),
            'percent' => $required->isEmpty() ? 100 : intdiv($done * 100, $required->count()),
            'done_ids' => array_values($doneIds),
        ];
    }

    /** A7: the first required item not done, else the first item. */
    public function continueItem(Enrolment $enrolment): ?string
    {
        $items = $this->items($enrolment->version_id);
        $done = Completion::where('enrolment_id', $enrolment->id)->pluck('item_id')->all();

        return $items->first(fn (Item $i) => $i->required && ! in_array($i->id, $done, true))?->id ?? $items->first()?->id;
    }

    /** A3: is a newer version of the course published than the one this learner takes? */
    public function newerVersion(Enrolment $enrolment): ?int
    {
        $published = Version::where('course_id', $enrolment->course_id)->where('status', Version::PUBLISHED)->value('version_no');

        return $published !== null && $published > $enrolment->version->version_no ? (int) $published : null;
    }

    /** A10: a provider left; its learners keep access for 90 days. */
    public function providerLeft(Provider $provider): void
    {
        $ends = now()->addDays(Enrolment::ACCESS_AFTER_PROVIDER_LEAVES_DAYS);
        Enrolment::whereIn('course_id', Course::where('provider_id', $provider->id)->select('id'))
            ->whereIn('status', Enrolment::CURRENT)->whereNull('access_ends_at')->get()
            ->each(function (Enrolment $e) use ($ends) {
                $e->forceFill(['access_ends_at' => $ends])->save();
                $this->event($e, 'access_ending');
            });
        app(LearnerNotices::class)->closing($provider); // M8.10 (N4)
    }

    /** A10: the daily move of active enrolments whose access has ended. Completed enrolments stay completed. */
    public function expireEnded(): int
    {
        $count = 0;
        Enrolment::where('status', Enrolment::ACTIVE)->whereNotNull('access_ends_at')->where('access_ends_at', '<=', now())->get()
            ->each(function (Enrolment $e) use (&$count) {
                DB::transaction(function () use ($e) {
                    $e->forceFill(['status' => Enrolment::EXPIRED])->save();
                    $this->event($e, 'expired');
                });
                $count++;
            });

        return $count;
    }

    /** @return Collection<int, Item> the pinned version's items in course order */
    public function items(string $versionId): Collection
    {
        return Item::query()->select('learning_items.*')
            ->join('learning_lessons', 'learning_lessons.id', '=', 'learning_items.lesson_id')
            ->join('learning_modules', 'learning_modules.id', '=', 'learning_lessons.module_id')
            ->where('learning_modules.version_id', $versionId)
            ->orderBy('learning_modules.position')->orderBy('learning_lessons.position')->orderBy('learning_items.position')
            ->get();
    }

    /** M8.7: the learner's own enrolment, locked, with full access and active (quiz attempts need both). */
    public function lockedActive(User $user, string $id): Enrolment
    {
        $enrolment = $this->locked($user, $id);
        abort_unless($enrolment->status === Enrolment::ACTIVE, 409, $this->closedMessage($enrolment));

        return $enrolment;
    }

    /** The learner's own enrolment, locked; 409 while paused or ended (unless `$needsAccess` is false); otherwise 404. */
    public function locked(User $user, string $id, bool $needsAccess = true): Enrolment
    {
        $enrolment = Enrolment::with(['course.provider', 'version'])->where('user_id', $user->id)->lockForUpdate()->find($id);
        abort_if($enrolment === null, 404);
        if ($needsAccess && $enrolment->status !== Enrolment::WITHDRAWN) {
            $access = $this->access($enrolment);
            abort_if($access === self::PAUSED, 409, 'This course is paused while YTP checks it. Your progress is kept.');
            abort_if($access === self::ENDED, 409, 'Your access to this course has ended. Your record is kept.');
        }

        return $enrolment;
    }

    /** An item of the enrolment's pinned version, or 404. */
    public function item(Enrolment $enrolment, string $itemId): Item
    {
        $item = $this->items($enrolment->version_id)->firstWhere('id', $itemId);
        abort_if($item === null, 404);

        return $item;
    }

    /** K6: a quiz is done only by passing it, never by a mark or an undo. */
    private function notQuiz(Item $item): void
    {
        abort_if($item->kind === Item::QUIZ, 409, 'Pass the quiz to complete it.');
    }

    /** A6: completed once every required item is done. */
    public function settle(Enrolment $enrolment): Enrolment
    {
        if ($enrolment->status === Enrolment::ACTIVE) {
            $p = $this->progress($enrolment);
            if ($p['done'] >= $p['required']) {
                $enrolment->forceFill(['status' => Enrolment::COMPLETED, 'completed_at' => now()])->save();
                $this->event($enrolment, 'completed');
                app(LearnerNotices::class)->completed($enrolment); // M8.10 (N4)
            }
        }

        return $enrolment;
    }

    private function closedMessage(Enrolment $enrolment): string
    {
        return match ($enrolment->status) {
            Enrolment::WITHDRAWN => 'You left this course. Enrol again to carry on.',
            Enrolment::EXPIRED => 'Your access to this course has ended. Your record is kept.',
            default => 'This course is finished.',
        };
    }

    private function event(Enrolment $enrolment, string $event): void
    {
        Event::create(['enrolment_id' => $enrolment->id, 'event' => $event]);
    }
}
