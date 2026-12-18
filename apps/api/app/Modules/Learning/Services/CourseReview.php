<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningLesson as Lesson;
use App\Modules\Learning\Models\LearningModule as Module;
use App\Modules\Learning\Models\LearningProvider as Provider;
use App\Modules\Learning\Models\LearningQuizOption as Option;
use App\Modules\Learning\Models\LearningQuizQuestion as Question;
use App\Modules\Learning\Models\LearningReview as Review;
use App\Modules\Learning\Models\LearningVersionEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The author's side of review (M8.4 §4.2; V2 to V5, V10 to V12): readiness, sending for review, withdrawing,
 * starting a new version, unpublishing and publishing again. Every move locks the version and checks access.
 */
class CourseReview
{
    public function __construct(
        private readonly CourseAuthors $authors,
        private readonly Courses $courses,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * V2: what still stops the open version being sent for review, as sentences for the editor. Empty when ready
     * (or when there is nothing to send).
     *
     * @return list<array{key: string, message: string}>
     */
    public function readiness(Version $version): array
    {
        $missing = [];
        $need = function (bool $ok, string $key, string $message) use (&$missing) {
            if (! $ok) {
                $missing[] = ['key' => $key, 'message' => $message];
            }
        };
        $need($version->summary !== null, 'summary', 'Write a summary on the Course page.');
        $need(count($version->objectives ?? []) > 0, 'objectives', 'Add at least one thing learners will learn.');
        $need($version->category_id !== null, 'category_id', 'Choose a category.');
        $need($version->level !== null, 'level', 'Choose a level.');
        $need($version->estimated_hours !== null, 'estimated_hours', 'Give the estimated hours.');
        $need($version->language !== 'other' || $version->language_other !== null, 'language_other', 'Name the language.');

        $modules = $version->modules()->with('lessons.items.document', 'lessons.items.videoHost', 'lessons.items.questions.options')->get();
        $need($modules->isNotEmpty(), 'structure', 'Add at least one module.');
        foreach ($modules as $module) {
            $need($module->lessons->isNotEmpty(), 'structure', "Add a lesson to the module \"{$module->title}\".");
            foreach ($module->lessons as $lesson) {
                $need($lesson->items->isNotEmpty(), 'structure', "Add an item to the lesson \"{$lesson->title}\".");
                foreach ($lesson->items as $item) {
                    if ($item->kind === 'file') {
                        $need($item->document !== null && $item->document->scan_status !== Document::PENDING, 'files', "Wait for the security check on \"{$item->title}\".");
                        $need($item->document === null || $item->document->scan_status === Document::PENDING || $item->document->isUsable(), 'files', "Replace the file in \"{$item->title}\": it didn't pass the security check.");
                    }
                    if ($item->kind === 'video') {
                        $need((bool) $item->videoHost?->active, 'videos', "The video site of \"{$item->title}\" is switched off. Choose another video.");
                    }
                    // M8.7 K11: every quiz has questions, each with a right answer marked.
                    if ($item->kind === Item::QUIZ) {
                        $need($item->questions->isNotEmpty(), 'quizzes', "Add a question to the quiz \"{$item->title}\".");
                        foreach ($item->questions as $question) {
                            $right = $question->options->where('is_correct', true)->count();
                            $need($question->options->count() >= 2 && ($question->kind === Question::SEVERAL ? $right >= 1 : $right === 1), 'quizzes',
                                "Check the right answers in the quiz \"{$item->title}\", question {$question->position}.");
                        }
                    }
                }
            }
        }
        $need($modules->flatMap->lessons->flatMap->items->contains('required', true), 'required', 'Make at least one item required, so learners can complete the course.');
        $finals = $modules->flatMap->lessons->flatMap->items->where('is_final', true);
        $need($finals->count() <= 1, 'quizzes', 'Only one quiz can be the final quiz.');
        $need($finals->every(fn (Item $i) => $i->required), 'quizzes', 'Make the final quiz required.');
        // M8.8 (L2): a certificate of completion needs a final quiz.
        $need($version->issues !== 'certificate' || $finals->isNotEmpty(), 'quizzes', 'A certificate of completion needs a final quiz.');
        if ($version->image_document_id !== null) {
            $image = $version->image;
            $need($image !== null && $image->scan_status !== Document::PENDING, 'image', 'Wait for the security check on the course image.');
            $need($image === null || $image->scan_status === Document::PENDING || $image->isUsable(), 'image', 'Replace the course image: it didn\'t pass the security check.');
        }
        $need($version->rights_confirmed_at !== null, 'rights', 'Confirm the rights declaration for this version.');

        return array_values(array_unique($missing, SORT_REGULAR));
    }

    /** Send the open version for review (V2). `$revision` is what the author saw (C7). */
    public function submit(User $user, string $courseId, int $revision): Version
    {
        $course = $this->authors->writable($user, $courseId);

        return DB::transaction(function () use ($user, $course, $revision) {
            $version = $this->courses->lockedDraft($course, $revision);
            $missing = $this->readiness($version);
            if ($missing !== []) {
                throw ValidationException::withMessages(['readiness' => array_column($missing, 'message')]);
            }
            VersionLog::move($version, Version::SUBMITTED, 'submitted', $user, null, ['submitted_at' => now(), 'decided_at' => null]);
            $this->audit->record('learning.course.submitted', $user, $course, metadata: ['course_id' => $course->id, 'version_id' => $version->id]);

            return $version;
        });
    }

    /** V3: take a submission back before a decision; a reviewer's turn ends. */
    public function withdraw(User $user, string $courseId): Version
    {
        $course = $this->authors->writable($user, $courseId);

        return DB::transaction(function () use ($user, $course) {
            $version = Version::where('course_id', $course->id)->whereIn('status', Version::WITH_YTP)->lockForUpdate()->first();
            abort_if($version === null, 409, 'This course isn\'t with YTP for review.');
            Review::where('version_id', $version->id)->whereNull('decided_at')->update(['decision' => 'withdrawn', 'decided_at' => now(), 'updated_at' => now()]);
            VersionLog::move($version, Version::DRAFT, 'withdrawn', $user);
            $this->audit->record('learning.course.withdrawn', $user, $course, metadata: ['course_id' => $course->id, 'version_id' => $version->id]);

            return $version;
        });
    }

    /**
     * V5, V10: a new draft copied from the latest published, unpublished or rejected version. The rights declaration
     * must be confirmed again.
     */
    public function startNewVersion(User $user, string $courseId): Version
    {
        $course = $this->authors->writable($user, $courseId);

        return DB::transaction(function () use ($user, $course) {
            Course::whereKey($course->id)->lockForUpdate()->first();
            abort_if($course->openVersion() !== null, 409, 'This course already has a version being written or reviewed.');
            $base = Version::where('course_id', $course->id)->whereIn('status', [Version::PUBLISHED, Version::UNPUBLISHED, Version::REJECTED])
                ->orderByDesc('version_no')->first();
            abort_if($base === null, 409, 'There is no version to start from.');
            $copy = $this->copy($user, $base, (int) Version::where('course_id', $course->id)->max('version_no') + 1);
            $this->audit->record('learning.course.version_started', $user, $course, metadata: ['course_id' => $course->id, 'version_id' => $copy->id, 'based_on' => $base->id]);

            return $copy;
        });
    }

    /** V11: no new learners; the version can be published again later. */
    public function unpublish(User $user, string $courseId): Version
    {
        $course = $this->authors->writable($user, $courseId);

        return DB::transaction(function () use ($user, $course) {
            $version = Version::where('course_id', $course->id)->where('status', Version::PUBLISHED)->lockForUpdate()->first();
            abort_if($version === null, 409, 'This course isn\'t published.');
            VersionLog::move($version, Version::UNPUBLISHED, 'unpublished', $user);
            $this->audit->record('learning.course.unpublished', $user, $course, metadata: ['course_id' => $course->id, 'version_id' => $version->id]);

            return $version;
        });
    }

    /** V11: publish the same reviewed version again, as long as no newer version was published since. */
    public function republish(User $user, string $courseId): Version
    {
        $course = $this->authors->writable($user, $courseId);

        return DB::transaction(function () use ($user, $course) {
            Course::whereKey($course->id)->lockForUpdate()->first();
            $version = $course->lastPublishedVersion();
            abort_if($version === null || $version->status !== Version::UNPUBLISHED, 409, 'There is no unpublished version to publish again.');
            // M8.10 (N9): a version YTP unpublished comes back only through a new reviewed version (or an appeal).
            abort_if(self::unpublishedByModeration($version->id), 409, 'YTP unpublished this version. Start a new version and send it for review instead.');
            $version = Version::whereKey($version->id)->lockForUpdate()->firstOrFail();
            VersionLog::move($version, Version::PUBLISHED, 'republished', $user, null, ['published_at' => now()]);
            $this->audit->record('learning.course.republished', $user, $course, metadata: ['course_id' => $course->id, 'version_id' => $version->id]);

            return $version;
        });
    }

    /** M8.10 (N9): was the version's latest unpublishing a moderator's? */
    public static function unpublishedByModeration(string $versionId): bool
    {
        return LearningVersionEvent::where('version_id', $versionId)->where('event', 'unpublished')
            ->orderByDesc('created_at')->orderByDesc('id')->value('reason') === 'moderation';
    }

    /** V12: a withdrawn provider's submissions go back to draft and its published versions are unpublished. */
    public function providerWithdrawn(Provider $provider, ?User $actor): void
    {
        $versions = Version::whereIn('course_id', Course::where('provider_id', $provider->id)->select('id'))
            ->whereIn('status', [...Version::WITH_YTP, Version::PUBLISHED])->lockForUpdate()->get();
        foreach ($versions as $version) {
            if ($version->status === Version::PUBLISHED) {
                VersionLog::move($version, Version::UNPUBLISHED, 'unpublished', $actor, 'provider_withdrawn');
            } else {
                Review::where('version_id', $version->id)->whereNull('decided_at')->update(['decision' => 'provider_withdrawn', 'decided_at' => now(), 'updated_at' => now()]);
                VersionLog::move($version, Version::DRAFT, 'returned', $actor, 'provider_withdrawn');
            }
        }
        // M8.6 (A10): enrolled learners keep access for 90 days.
        app(Enrolments::class)->providerLeft($provider);
    }

    /** A deep copy of a version as a new draft, each part remembering where it came from (V14). */
    private function copy(User $user, Version $base, int $versionNo): Version
    {
        $copy = Version::create([
            ...$base->only(['course_id', 'title', 'summary', 'objectives', 'level', 'language', 'language_other', 'estimated_hours', 'prerequisites', 'issues', 'access', 'third_party_material']),
            'category_id' => $base->category?->active ? $base->category_id : null,
            'image_document_id' => $base->image?->isUsable() ? $base->image_document_id : null,
            'version_no' => $versionNo, 'status' => Version::DRAFT, 'created_by' => $user->id, 'based_on_version_id' => $base->id,
        ]);
        foreach ($base->modules()->with('lessons.items.questions.options')->get() as $module) {
            $m = Module::create([...$module->only(['position', 'title', 'summary']), 'version_id' => $copy->id, 'copied_from_id' => $module->id]);
            foreach ($module->lessons as $lesson) {
                $l = Lesson::create([...$lesson->only(['position', 'title', 'summary']), 'module_id' => $m->id, 'copied_from_id' => $lesson->id]);
                foreach ($lesson->items as $item) {
                    $i = Item::create([
                        ...$item->only(['position', 'kind', 'title', 'required', 'body', 'document_id', 'file_mode', 'url', 'source_url', 'video_host_id', 'summary', 'pass_mark', 'max_attempts', 'is_final']),
                        'lesson_id' => $l->id, 'copied_from_id' => $item->id,
                    ]);
                    // M8.7: a quiz's questions and options come along.
                    foreach ($item->questions as $question) {
                        $q = Question::create([...$question->only(['position', 'kind', 'text', 'explanation']), 'item_id' => $i->id, 'copied_from_id' => $question->id]);
                        foreach ($question->options as $option) {
                            Option::create([...$option->only(['position', 'text']), 'is_correct' => $option->is_correct, 'question_id' => $q->id, 'copied_from_id' => $option->id]);
                        }
                    }
                }
            }
        }
        VersionLog::author($copy->id, $user->id);
        VersionLog::event($copy, 'version_started', null, Version::DRAFT, $user);

        return $copy;
    }
}
