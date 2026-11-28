<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Models\Country;
use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\ReferenceItem;
use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\SkillCategory;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Selectable reference data (active entries only). Slugs are stable
 * identifiers for clients; ids are used in profile payloads.
 */
class ReferenceController extends Controller
{
    public function industries(): JsonResponse
    {
        return $this->list(Industry::class);
    }

    public function provinces(): JsonResponse
    {
        // Districts are not exposed until an approved official dataset is imported (D-037).
        return $this->list(Province::class);
    }

    public function languages(): JsonResponse
    {
        return $this->list(Language::class, fn (Language $l) => ['alternative_names' => $l->alternative_names ?? []]);
    }

    /** ISO 3166-1 alpha-2 countries (D-049), ordered by name. */
    public function countries(): JsonResponse
    {
        return $this->list(Country::class, fn (Country $c) => ['iso_alpha2' => $c->iso_alpha2], 'name');
    }

    /** Active skill categories (D-072), in catalogue order. */
    public function skillCategories(): JsonResponse
    {
        $items = SkillCategory::where('status', 'active')->orderBy('sort_order')->get()
            ->map(fn (SkillCategory $c) => ['id' => $c->id, 'slug' => $c->slug, 'name' => $c->name, 'description' => $c->description]);

        return response()->json(['data' => $items])->header('Cache-Control', 'private, max-age=300');
    }

    /**
     * Search active catalogue skills by name or alias (D-056). Exact matches
     * first, then prefix, word-prefix and contains matches. Users who do not
     * find a skill add it in their own words (D-064); search never gates.
     */
    public function skills(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:80'],
            'category' => ['nullable', 'uuid'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);
        $key = TermKey::of((string) ($data['search'] ?? ''));
        if (mb_strlen($key) < 2 && empty($data['category'])) {
            throw ValidationException::withMessages(['search' => 'Type at least 2 characters or choose a category.']);
        }

        $query = Skill::with(['category', 'aliases'])->where('status', Skill::ACTIVE);
        if (! empty($data['category'])) {
            $query->where('skill_category_id', $data['category']);
        }
        if ($key !== '') {
            $like = '%'.addcslashes($key, '%_\\').'%';
            $query->where(fn ($q) => $q->where('name_key', 'like', $like)->orWhereHas('aliases', fn ($a) => $a->where('alias_key', 'like', $like)));
        }

        $rank = function (string $candidate) use ($key): int {
            if ($key === '') {
                return 4;
            }

            return match (true) {
                $candidate === $key => 0,
                str_starts_with($candidate, $key) => 1,
                str_contains(' '.$candidate, ' '.$key) => 2,
                str_contains($candidate, $key) => 3,
                default => 9,
            };
        };

        $results = $query->get()->map(function (Skill $s) use ($rank) {
            $nameRank = $rank($s->name_key);
            $alias = $s->aliases->sortBy(fn ($a) => $rank($a->alias_key))->first();
            $aliasRank = $alias ? $rank($alias->alias_key) : 9;

            return [
                'rank' => min($nameRank, $aliasRank),
                'name' => $s->name,
                'item' => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'category' => $s->category ? ['id' => $s->category->id, 'name' => $s->category->name] : null,
                    'type' => $s->skill_type,
                    'matched_alias' => $aliasRank < $nameRank ? $alias->alias : null,
                ],
            ];
        })->sortBy([['rank', 'asc'], fn ($a, $b) => strcasecmp($a['name'], $b['name'])])
            ->take($data['limit'] ?? 20)->pluck('item')->values();

        return response()->json(['data' => $results])->header('Cache-Control', 'private, max-age=60');
    }

    /**
     * @param  class-string<ReferenceItem>  $model
     */
    private function list(string $model, ?callable $extra = null, ?string $orderBy = null): JsonResponse
    {
        $query = $model::query()->active();
        if ($orderBy !== null) {
            $query->reorder($orderBy);
        }
        $items = $query->get()->map(fn (ReferenceItem $i) => [
            'id' => $i->id,
            'slug' => $i->slug,
            'name' => $i->name,
        ] + ($extra ? $extra($i) : []));

        return response()->json(['data' => $items])->header('Cache-Control', 'private, max-age=300');
    }
}
