<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningVersionEvent as Event;
use App\Modules\Learning\Models\LearningVideoHost as VideoHost;
use App\Modules\Learning\Services\CourseAuthors;
use App\Modules\Learning\Services\CourseInstructors;
use App\Modules\Learning\Services\CourseReview;
use Illuminate\Support\Facades\DB;

/** JSON shapes for course authoring (M8.3). Never another person's email. */
class CoursePresenter
{
    /** @return array<string, mixed> */
    public static function summary(Course $course, ?Version $version, string $access): array
    {
        return [
            'id' => $course->id, 'slug' => $course->slug, 'status' => $course->status, 'access' => $access,
            'title' => $version?->title, 'version_status' => $version?->status,
            'provider' => self::provider($course),
            'modules' => $version === null ? 0 : $version->modules()->count(),
            'published_version_no' => $course->publishedVersion()?->version_no,
            // M8.6 (A11): how many people are taking or have finished the course.
            'learners' => Enrolment::where('course_id', $course->id)->whereIn('status', ['active', 'completed'])->count(),
            'updated_at' => ($version?->updated_at ?? $course->updated_at)->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function full(User $user, Course $course, CourseAuthors $authors): array
    {
        $version = $course->currentVersion();
        abort_if($version === null, 404);
        $access = (string) $authors->courseAccess($user, $course);
        $isOrg = $course->provider->organisation_id !== null;

        $write = $access === CourseAuthors::WRITE;
        $open = in_array($version->status, Version::OPEN, true);
        $last = $course->lastPublishedVersion();

        return [
            ...self::summary($course, $version, $access),
            'read_only_reason' => $authors->readOnlyReason($user, $course),
            // M8.4: what the editor may do with this version.
            'editable' => $write && in_array($version->status, Version::EDITABLE, true),
            'readiness' => in_array($version->status, Version::EDITABLE, true) ? app(CourseReview::class)->readiness($version) : [],
            'can' => [
                'submit' => $write && in_array($version->status, Version::EDITABLE, true),
                'withdraw' => $write && in_array($version->status, Version::WITH_YTP, true),
                'start_version' => $write && ! $open && Version::where('course_id', $course->id)->whereIn('status', [Version::PUBLISHED, Version::UNPUBLISHED, Version::REJECTED])->exists(),
                'unpublish' => $write && $last?->status === Version::PUBLISHED,
                'republish' => $write && $last?->status === Version::UNPUBLISHED,
                'delete' => $write && ! Version::where('course_id', $course->id)->where(fn ($q) => $q->where('status', '<>', Version::DRAFT)->orWhereNotNull('submitted_at'))->exists(),
            ],
            'published' => $last === null ? null : ['version_no' => $last->version_no, 'status' => $last->status, 'published_at' => $last->published_at?->toIso8601ZuluString()],
            // M8.7 (§5): the right answers for the provider's authors and owners, never for instructors.
            ...self::content($version, $authors->providerAccess($user, $course->provider) !== null),
            'instructors' => $isOrg ? app(CourseInstructors::class)->candidates($user, $course) : [],
            'is_organisation' => $isOrg,
        ];
    }

    /**
     * One version's page fields and structure (M8.3; shared with the staff review page in M8.4). `$keys`: include the
     * quizzes' right answers and explanations (authors and reviewers only; R11).
     *
     * @return array{version: array<string, mixed>, modules: list<array<string, mixed>>}
     */
    public static function content(Version $version, bool $keys = false): array
    {
        $version->loadMissing(['category', 'image', 'modules.lessons.items.document', 'modules.lessons.items.videoHost', 'modules.lessons.items.questions.options']);
        $marks = self::moderationMarks($version);

        return [
            'version' => [
                'id' => $version->id, 'version_no' => $version->version_no, 'status' => $version->status, 'revision' => $version->revision,
                'submitted_at' => $version->submitted_at?->toIso8601ZuluString(), 'decided_at' => $version->decided_at?->toIso8601ZuluString(),
                'published_at' => $version->published_at?->toIso8601ZuluString(),
                'title' => $version->title, 'summary' => $version->summary, 'objectives' => $version->objectives ?? [],
                'category_id' => $version->category_id, 'category' => $version->category?->name,
                'level' => $version->level, 'language' => $version->language, 'language_other' => $version->language_other,
                'estimated_hours' => $version->estimated_hours === null ? null : (float) $version->estimated_hours,
                'prerequisites' => $version->prerequisites, 'issues' => $version->issues, 'access' => $version->access,
                'image' => self::document($version->image),
                'rights' => [
                    'confirmed' => $version->rights_confirmed_at !== null,
                    'confirmed_at' => $version->rights_confirmed_at?->toIso8601ZuluString(),
                    'third_party_material' => $version->third_party_material,
                ],
            ],
            'modules' => $version->modules->map(fn ($m) => [
                'id' => $m->id, 'position' => $m->position, 'title' => $m->title, 'summary' => $m->summary,
                'lessons' => $m->lessons->map(fn ($l) => [
                    'id' => $l->id, 'position' => $l->position, 'title' => $l->title, 'summary' => $l->summary,
                    'items' => $l->items->map(fn (Item $i) => [...self::item($i, $keys), ...($marks[$i->id] ?? ['hidden_by_ytp' => false, 'hidden_earlier_in' => null])])->all(),
                ])->all(),
            ])->all(),
        ];
    }

    /**
     * M8.10 (N8): which of the version's items YTP hid, and which were copied from an item YTP hid in an earlier
     * version (with that version's number), for the author and the reviewer.
     *
     * @return array<string, array{hidden_by_ytp: bool, hidden_earlier_in: ?int}>
     */
    public static function moderationMarks(Version $version): array
    {
        $items = $version->modules->flatMap(fn ($m) => $m->lessons->flatMap(fn ($l) => $l->items));
        $ids = $items->pluck('id')->merge($items->pluck('copied_from_id'))->filter()->unique()->values()->all();
        if ($ids === []) {
            return [];
        }
        $hidden = DB::table('learning_hidden_items')->whereIn('learning_hidden_items.item_id', $ids)
            ->join('learning_items', 'learning_items.id', '=', 'learning_hidden_items.item_id')
            ->join('learning_lessons', 'learning_lessons.id', '=', 'learning_items.lesson_id')
            ->join('learning_modules', 'learning_modules.id', '=', 'learning_lessons.module_id')
            ->join('learning_course_versions', 'learning_course_versions.id', '=', 'learning_modules.version_id')
            ->pluck('learning_course_versions.version_no', 'learning_hidden_items.item_id');
        $marks = [];
        foreach ($items as $item) {
            $own = $hidden->has($item->id);
            $earlier = $item->copied_from_id !== null && $hidden->has($item->copied_from_id) ? (int) $hidden[$item->copied_from_id] : null;
            if ($own || $earlier !== null) {
                $marks[$item->id] = ['hidden_by_ytp' => $own, 'hidden_earlier_in' => $earlier];
            }
        }

        return $marks;
    }

    /**
     * A course's history (M8.4): every version step, newest first, with the reviewers' messages. Authors see
     * "YTP reviewer" (V8); staff (`$staff`) see names.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(Course $course, bool $staff): array
    {
        $versions = Version::where('course_id', $course->id)->pluck('version_no', 'id');
        $staffEvents = ['claimed', 'released', 'taken_over'];

        return Event::with(['actor', 'review'])->whereIn('version_id', $versions->keys())->orderByDesc('created_at')->orderByDesc('id')->get()
            ->filter(fn (Event $e) => $staff || ! in_array($e->event, $staffEvents, true))
            ->map(function (Event $e) use ($versions, $staff) {
                $byReviewer = in_array($e->event, ['claimed', 'released', 'taken_over', 'approved', 'changes_requested', 'rejected', 'published', 'superseded'], true) && $e->reason === null;

                return [
                    'id' => $e->id, 'version_no' => $versions[$e->version_id], 'event' => $e->event, 'from' => $e->from_status, 'to' => $e->to_status,
                    'at' => $e->created_at->toIso8601ZuluString(), 'reason' => $e->reason,
                    'by' => $byReviewer && ! $staff ? 'YTP reviewer' : ($e->actor?->full_name ?? ($e->actor_id === null ? 'YTP' : 'Deleted account')),
                    'message' => $e->review?->message,
                ];
            })->values()->all();
    }

    /** @return array<string, mixed> */
    public static function item(Item $i, bool $keys = false): array
    {
        return [
            'id' => $i->id, 'position' => $i->position, 'kind' => $i->kind, 'title' => $i->title, 'required' => $i->required,
            'body' => $i->body, 'file' => $i->kind === 'file' ? [...(array) self::document($i->document), 'mode' => $i->file_mode] : null,
            'url' => $i->url, 'source_url' => $i->source_url,
            'video_host' => $i->videoHost === null ? null : ['id' => $i->videoHost->id, 'name' => $i->videoHost->name],
            'summary' => $i->summary,
            'quiz' => $i->kind !== Item::QUIZ ? null : [
                'pass_mark' => $i->pass_mark, 'max_attempts' => $i->max_attempts, 'is_final' => $i->is_final,
                'questions' => $i->questions->map(fn ($q) => [
                    'id' => $q->id, 'position' => $q->position, 'kind' => $q->kind, 'text' => $q->text,
                    ...($keys ? ['explanation' => $q->explanation] : []),
                    'options' => $q->options->map(fn ($o) => ['id' => $o->id, 'text' => $o->text, ...($keys ? ['is_correct' => $o->is_correct] : [])])->all(),
                ])->all(),
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function document(?Document $d): ?array
    {
        if ($d === null) {
            return null;
        }

        return [
            'document_id' => $d->id, 'name' => $d->deleted_at === null ? $d->original_name : null,
            'extension' => $d->extension, 'size_bytes' => $d->size_bytes,
            'scan_status' => $d->deleted_at === null ? $d->scan_status : 'removed',
        ];
    }

    /** @return array<string, mixed> */
    public static function provider(Course $course): array
    {
        $p = $course->provider;

        return ['id' => $p->id, 'kind' => $p->organisation_id !== null ? 'organisation' : 'trainer', 'public_name' => $p->public_name, 'organisation_id' => $p->organisation_id, 'status' => $p->status];
    }

    /** @return array<string, mixed> */
    public static function host(VideoHost $h): array
    {
        return ['id' => $h->id, 'name' => $h->name, 'domains' => $h->domains, 'active' => $h->active, 'seeded' => $h->key !== null];
    }
}
