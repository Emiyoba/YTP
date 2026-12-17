<?php

namespace App\Modules\Learning\Services;

use App\Modules\Documents\Models\Document;
use App\Modules\Learning\Models\LearningCategory as Category;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningProvider as Provider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The public Learning Centre catalogue (M8.5, D-238). Only the published version of an active course whose provider
 * is approved is ever shown (B2). Never people's names or emails, document ids or file names, item content, links,
 * video addresses, instructors, reviews or version history (B6, B7).
 */
class Catalogue
{
    public const PER_PAGE = 12;

    /** B5: estimated hours: under 2, 2 to 10, over 10. */
    public const LENGTHS = ['short', 'medium', 'long'];

    public const PROVIDER_TYPES = ['organisation', 'trainer'];

    /** @return Builder<Version> published versions anyone may see */
    public function listed(): Builder
    {
        return Version::query()->select('learning_course_versions.*')
            ->where('learning_course_versions.status', Version::PUBLISHED)
            ->join('learning_courses', 'learning_courses.id', '=', 'learning_course_versions.course_id')
            ->join('learning_providers', 'learning_providers.id', '=', 'learning_courses.provider_id')
            ->where('learning_courses.status', Course::ACTIVE)
            ->where('learning_providers.status', Provider::APPROVED);
    }

    /**
     * B4, B5: search and filters. `q` uses full-text search over title, summary and objectives, or the provider's
     * public name.
     *
     * @param  array<string, mixed>  $f
     * @return Builder<Version>
     */
    public function search(array $f): Builder
    {
        $query = $this->listed()->with(['course.provider', 'category', 'image']);
        $q = $f['q'] ?? null;
        if ($q !== null && $q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(fn (Builder $w) => $w
                ->whereRaw("learning_course_versions.search_vector @@ websearch_to_tsquery('english', ?)", [$q])
                ->orWhere('learning_providers.public_name', 'ilike', $like));
        }
        if (! empty($f['category'])) {
            $query->whereIn('learning_course_versions.category_id', Category::where('slug', $f['category'])->select('id'));
        }
        foreach (['level', 'language'] as $key) {
            if (! empty($f[$key])) {
                $query->where("learning_course_versions.{$key}", $f[$key]);
            }
        }
        if (($f['provider_type'] ?? null) === 'organisation') {
            $query->whereNotNull('learning_providers.organisation_id');
        } elseif (($f['provider_type'] ?? null) === 'trainer') {
            $query->whereNull('learning_providers.organisation_id');
        }
        $hours = 'learning_course_versions.estimated_hours';
        match ($f['length'] ?? null) {
            'short' => $query->where($hours, '<', 2),
            'medium' => $query->whereBetween($hours, [2, 10]),
            'long' => $query->where($hours, '>', 10),
            default => null,
        };
        if ($q !== null && $q !== '') {
            $query->orderByRaw("ts_rank(learning_course_versions.search_vector, websearch_to_tsquery('english', ?)) DESC", [$q]);
        }

        return $query->orderByDesc('learning_course_versions.published_at')->orderBy('learning_course_versions.id');
    }

    /** B6, B11: the listed version of the course with this slug, or null. */
    public function course(string $slug): ?Version
    {
        return $this->listed()->where('learning_courses.slug', $slug)
            ->with(['course.provider.organisation', 'category', 'image', 'modules.lessons.items'])->first();
    }

    /** B12: active categories with how many listed courses each has (only those with courses). */
    public function categories(): array
    {
        $counts = $this->listed()->reorder()->select('learning_course_versions.category_id', DB::raw('count(*) as n'))
            ->whereNotNull('learning_course_versions.category_id')->groupBy('learning_course_versions.category_id')
            ->pluck('n', 'category_id');

        return Category::where('active', true)->ordered()->get()
            ->map(fn (Category $c) => ['slug' => $c->slug, 'name' => $c->name, 'courses' => (int) ($counts[$c->id] ?? 0)])
            ->all();
    }

    /** B9: a course's public image, only when it belongs to the listed version and is usable. */
    public function image(string $slug): ?Document
    {
        $image = $this->listed()->where('learning_courses.slug', $slug)->with('image')->first()?->image;

        return $image !== null && $image->isUsable() ? $image : null;
    }

    /** @return list<array{slug: string, updated_at: string}> B13 */
    public function sitemapEntries(): array
    {
        return $this->listed()->with('course')->orderByDesc('learning_course_versions.published_at')->limit(5000)->get()
            ->map(fn (Version $v) => ['slug' => $v->course->slug, 'updated_at' => ($v->published_at ?? $v->updated_at)->toIso8601ZuluString()])
            ->all();
    }

    /** @return array<string, mixed> the card in results */
    public function summary(Version $v): array
    {
        $provider = $v->course->provider;

        return [
            'slug' => $v->course->slug,
            'title' => $v->title,
            'summary' => $v->summary,
            'category' => $v->category === null ? null : ['slug' => $v->category->slug, 'name' => $v->category->name],
            'level' => $v->level,
            'language' => $v->language,
            'language_other' => $v->language_other,
            'estimated_hours' => $v->estimated_hours === null ? null : (float) $v->estimated_hours,
            'has_image' => $v->image !== null && $v->image->isUsable(),
            'provider' => ['name' => $provider->public_name, 'kind' => $provider->organisation_id !== null ? 'organisation' : 'trainer'],
            'published_at' => $v->published_at?->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> B6, B8: the course page */
    public function page(Version $v): array
    {
        $provider = $v->course->provider;
        $org = $provider->organisation;
        $orgPage = $org !== null && $org->isVerified() && ! $org->isSuspended();

        return [
            ...$this->summary($v),
            'objectives' => $v->objectives ?? [],
            // M8.6 (A1): open courses take enrolments; invitation-only ones wait for M8.9.
            'access' => $v->access,
            'prerequisites' => $v->prerequisites,
            // M8.8 (L2): what learners get at the end.
            'awards' => $v->issues, // M8.8: what a learner gets at the end (public; the internal field name stays private)
            'provider' => [
                ...$this->summary($v)['provider'],
                'about' => $provider->about,
                'organisation_id' => $orgPage ? $org->id : null,
            ],
            'outline' => $v->modules->map(fn ($m) => [
                'title' => $m->title,
                'summary' => $m->summary,
                'lessons' => $m->lessons->map(fn ($l) => [
                    'title' => $l->title,
                    'items' => $l->items->countBy('kind')->all(),
                    'required' => $l->items->filter(fn (Item $i) => $i->required)->count(),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
