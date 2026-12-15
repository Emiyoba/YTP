<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningVideoHost as VideoHost;
use App\Modules\Learning\Services\CourseAuthors;
use App\Modules\Learning\Services\CourseInstructors;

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
            'updated_at' => ($version?->updated_at ?? $course->updated_at)->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function full(User $user, Course $course, CourseAuthors $authors): array
    {
        $version = $course->openVersion();
        abort_if($version === null, 404);
        $version->load(['category', 'image', 'modules.lessons.items.document', 'modules.lessons.items.videoHost']);
        $access = (string) $authors->courseAccess($user, $course);
        $isOrg = $course->provider->organisation_id !== null;

        return [
            ...self::summary($course, $version, $access),
            'read_only_reason' => $authors->readOnlyReason($user, $course),
            'version' => [
                'id' => $version->id, 'version_no' => $version->version_no, 'status' => $version->status, 'revision' => $version->revision,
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
                    'items' => $l->items->map(fn (Item $i) => self::item($i))->all(),
                ])->all(),
            ])->all(),
            'instructors' => $isOrg ? app(CourseInstructors::class)->candidates($user, $course) : [],
            'is_organisation' => $isOrg,
        ];
    }

    /** @return array<string, mixed> */
    public static function item(Item $i): array
    {
        return [
            'id' => $i->id, 'position' => $i->position, 'kind' => $i->kind, 'title' => $i->title, 'required' => $i->required,
            'body' => $i->body, 'file' => $i->kind === 'file' ? [...(array) self::document($i->document), 'mode' => $i->file_mode] : null,
            'url' => $i->url, 'source_url' => $i->source_url,
            'video_host' => $i->videoHost === null ? null : ['id' => $i->videoHost->id, 'name' => $i->videoHost->name],
            'summary' => $i->summary,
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
