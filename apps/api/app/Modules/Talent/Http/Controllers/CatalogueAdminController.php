<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use App\Modules\Talent\Models\CatalogueTerm;
use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\SkillAlias;
use App\Modules\Talent\Models\SkillCategory;
use App\Modules\Talent\Services\CatalogueAdmin;
use App\Modules\Talent\Services\CatalogueReview;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * IAZ catalogue administration (D-056, D-071). Routes require
 * skills.catalogue.manage. Responses contain catalogue data and anonymous
 * term summaries only: never a user, profile, document or CV.
 */
class CatalogueAdminController extends Controller
{
    private const STATUSES = ['active', 'inactive', 'retired'];

    public function __construct(
        private readonly CatalogueAdmin $catalogue,
        private readonly CatalogueReview $review,
    ) {}

    // Categories ------------------------------------------------------------

    public function categories(): JsonResponse
    {
        $counts = Skill::selectRaw('skill_category_id, count(*) as n')->groupBy('skill_category_id')->pluck('n', 'skill_category_id');

        return response()->json(['data' => SkillCategory::orderBy('sort_order')->get()->map(fn (SkillCategory $c) => $this->category($c) + [
            'skill_count' => (int) ($counts[$c->id] ?? 0),
        ])]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80', Rule::unique('skill_categories', 'name')],
            'description' => ['required', 'string', 'min:2', 'max:300'],
        ]);

        return response()->json(['data' => $this->category($this->catalogue->createCategory($request->user(), $this->clean($data)))], 201);
    }

    public function updateCategory(Request $request, string $category): JsonResponse
    {
        $model = SkillCategory::findOrFail($category);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:80', Rule::unique('skill_categories', 'name')->ignore($model->id)],
            'description' => ['sometimes', 'required', 'string', 'min:2', 'max:300'],
            'status' => ['sometimes', 'required', Rule::in(self::STATUSES)],
            'sort_order' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000'],
        ]);

        return response()->json(['data' => $this->category($this->catalogue->updateCategory($request->user(), $model, $this->clean($data)))]);
    }

    // Skills ------------------------------------------------------------------

    public function skills(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'category' => ['nullable', 'uuid'],
        ]);
        $key = TermKey::of((string) ($data['search'] ?? ''));

        $page = Skill::with(['category', 'aliases', 'replacedBy'])
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($data['category'] ?? null, fn ($q, $c) => $q->where('skill_category_id', $c))
            ->when($key !== '', function ($q) use ($key) {
                $like = '%'.addcslashes($key, '%_\\').'%';
                $q->where(fn ($w) => $w->where('name_key', 'like', $like)->orWhereHas('aliases', fn ($a) => $a->where('alias_key', 'like', $like)));
            })
            ->orderBy('name')->paginate(25);

        return response()->json([
            'data' => collect($page->items())->map(fn (Skill $s) => $this->skill($s)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()],
        ]);
    }

    public function showSkill(string $skill): JsonResponse
    {
        return response()->json(['data' => $this->skill(Skill::with(['category', 'aliases', 'replacedBy'])->findOrFail($skill))]);
    }

    public function storeSkill(Request $request): JsonResponse
    {
        $data = $this->clean($request->validate($this->skillRules(false)));
        $skill = $this->catalogue->createSkill($request->user(), $data);

        return response()->json(['data' => $this->skill($skill->fresh(['category', 'aliases', 'replacedBy']))], 201);
    }

    public function updateSkill(Request $request, string $skill): JsonResponse
    {
        $model = Skill::findOrFail($skill);
        $data = $this->clean($request->validate($this->skillRules(true)));
        $this->catalogue->updateSkill($request->user(), $model, $data);

        return response()->json(['data' => $this->skill($model->fresh(['category', 'aliases', 'replacedBy']))]);
    }

    public function storeAlias(Request $request, string $skill): JsonResponse
    {
        $model = Skill::findOrFail($skill);
        $data = $this->clean($request->validate(['alias' => ['required', 'string', 'min:1', 'max:80']]));
        $this->catalogue->addAlias($request->user(), $model, $data['alias']);

        return response()->json(['data' => $this->skill($model->fresh(['category', 'aliases', 'replacedBy']))], 201);
    }

    public function destroyAlias(Request $request, string $skill, string $alias): Response
    {
        $model = Skill::findOrFail($skill);
        $this->catalogue->removeAlias($request->user(), $model, SkillAlias::where('skill_id', $model->id)->findOrFail($alias));

        return response()->noContent();
    }

    // Anonymous review of custom terms ---------------------------------------

    public function terms(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(CatalogueTerm::KINDS)],
            'status' => ['nullable', Rule::in(CatalogueTerm::STATUSES)],
        ]);

        return response()->json([
            'data' => $this->review->list($data['kind'], $data['status'] ?? 'open'),
            'threshold' => CatalogueTerm::REVIEW_THRESHOLD,
        ]);
    }

    public function decideTerm(Request $request, string $kind, string $action): JsonResponse
    {
        $rules = ['term_key' => ['required', 'string', 'max:80']];
        $rules += match ($action) {
            'add' => $this->skillRules(false),
            'alias' => $kind === 'skill' ? ['skill_id' => ['required', 'uuid']] : ['language_id' => ['required', 'uuid']],
            'dismiss' => ['note' => ['nullable', 'string', 'max:500']],
            default => [],
        };
        $data = $this->clean($request->validate($rules));

        $term = $this->review->decide($request->user(), $kind, $action, $data['term_key'], $data);

        return response()->json(['data' => ['term_key' => $term->term_key, 'kind' => $term->kind, 'status' => $term->status]]);
    }

    // -------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function skillRules(bool $partial): array
    {
        $req = $partial ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => [...$req, 'string', 'min:1', 'max:80'],
            'skill_category_id' => [...$req, 'uuid', Rule::exists('skill_categories', 'id')->where('status', 'active')],
            'skill_type' => [...$req, Rule::in(['technical', 'transferable'])],
            'description' => ['sometimes', 'nullable', 'string', 'max:300'],
            'status' => $partial ? ['sometimes', 'required', Rule::in(self::STATUSES)] : ['prohibited'],
            'replaced_by_skill_id' => $partial ? ['sometimes', 'nullable', 'uuid'] : ['prohibited'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function clean(array $data): array
    {
        foreach (['name', 'description', 'alias', 'note'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = SaveTalentProfileRequest::plainText($data[$field]);
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function category(SkillCategory $c): array
    {
        return ['id' => $c->id, 'slug' => $c->slug, 'name' => $c->name, 'description' => $c->description, 'status' => $c->status, 'sort_order' => $c->sort_order];
    }

    /** @return array<string, mixed> */
    private function skill(Skill $s): array
    {
        return [
            'id' => $s->id,
            'slug' => $s->slug,
            'name' => $s->name,
            'category' => $s->category ? ['id' => $s->category->id, 'name' => $s->category->name] : null,
            'type' => $s->skill_type,
            'description' => $s->description,
            'status' => $s->status,
            'source' => $s->source,
            'aliases' => $s->aliases->sortBy('alias')->values()->map(fn (SkillAlias $a) => ['id' => $a->id, 'alias' => $a->alias]),
            'replaced_by' => $s->replacedBy ? ['id' => $s->replacedBy->id, 'name' => $s->replacedBy->name] : null,
            'updated_at' => $s->updated_at?->toIso8601ZuluString(),
        ];
    }
}
