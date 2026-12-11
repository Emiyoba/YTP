<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\MentorshipMaterial as Material;
use App\Modules\Mentorship\Models\MentorshipModule as Module;
use App\Modules\Mentorship\Models\MentorshipModuleAssignment as Assignment;
use App\Modules\Mentorship\Models\MentorshipModuleItem as Item;
use App\Modules\Mentorship\Services\Library;
use App\Modules\Mentorship\Services\MentorshipWork;
use App\Modules\Mentorship\Services\Modules;
use App\Modules\Mentorship\Services\OrganisationLibrary;
use App\Modules\Mentorship\Services\WorkPresenter;
use App\Modules\Mentorship\Support\ContentOwner;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M7.6b "Modules" (M7_6_PLAN §4.3, D-170, N7 to N9, N11). The builder handlers serve a mentor's modules and,
 * under the Employer workspace, an organisation's for its content managers; ids are read from the route by
 * name so both route shapes work. A mentor assigns, the mentee works through items, and either opens a
 * resource while the assignment is open. Content managers never see assignments, progress or answers.
 */
class MentorshipModulesController extends Controller
{
    public function __construct(
        private readonly Modules $modules,
        private readonly Library $library,
        private readonly MentorshipWork $work,
        private readonly WorkPresenter $present,
        private readonly OrganisationLibrary $organisations,
    ) {}

    /* The builder ---------------------------------------------------------------------------- */

    public function index(Request $request): JsonResponse
    {
        $owner = $this->owner($request);

        return response()->json([
            'data' => $this->modules->list($owner)->map(fn (Module $m) => $this->module($m))->values(),
            'meta' => [
                'max_items' => Module::MAX_ITEMS, 'max_modules' => Module::MAX_PER_OWNER, 'disclaimer' => Modules::DISCLAIMER,
                // Library items a resource item may use: the same owner's active items (N7).
                'materials' => $owner->scope(Material::query())->where('status', Material::ACTIVE)->orderBy('title')->limit(300)->get(['id', 'title', 'kind'])
                    ->map(fn (Material $m) => ['id' => $m->id, 'title' => $m->title, 'kind' => $m->kind])->values(),
            ],
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->module($this->modules->own($this->owner($request), $this->id($request, 'module')), true)]);
    }

    public function store(Request $request): JsonResponse
    {
        [$module, $warning] = $this->modules->create($this->owner($request), $this->details($request->validate($this->rules())));

        return response()->json(['data' => $this->module($module->fresh(), true), 'online_only_warning' => $warning], 201);
    }

    public function update(Request $request): JsonResponse
    {
        [$module, $warning] = $this->modules->update($this->owner($request), $this->id($request, 'module'), $this->details($request->validate($this->rules())));

        return response()->json(['data' => $this->module($module, true), 'online_only_warning' => $warning]);
    }

    public function publish(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->module($this->modules->publish($this->owner($request), $this->id($request, 'module')), true)]);
    }

    public function archive(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->module($this->modules->archive($this->owner($request), $this->id($request, 'module')), true)]);
    }

    public function addItem(Request $request): JsonResponse
    {
        $data = $request->validate($this->itemRules() + ['kind' => ['required', Rule::in(Item::KINDS)]]);
        $owner = $this->owner($request);
        [, $warning] = $this->modules->addItem($owner, $this->id($request, 'module'), $this->itemDetails($data));

        return response()->json(['data' => $this->module($this->modules->own($owner, $this->id($request, 'module')), true), 'online_only_warning' => $warning], 201);
    }

    public function updateItem(Request $request): JsonResponse
    {
        $data = $request->validate($this->itemRules());
        $owner = $this->owner($request);
        [, $warning] = $this->modules->updateItem($owner, $this->id($request, 'module'), $this->id($request, 'item'), $this->itemDetails($data));

        return response()->json(['data' => $this->module($this->modules->own($owner, $this->id($request, 'module')), true), 'online_only_warning' => $warning]);
    }

    public function moveItem(Request $request): JsonResponse
    {
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $owner = $this->owner($request);
        $this->modules->moveItem($owner, $this->id($request, 'module'), $this->id($request, 'item'), $data['direction']);

        return response()->json(['data' => $this->module($this->modules->own($owner, $this->id($request, 'module')), true)]);
    }

    public function removeItem(Request $request): JsonResponse
    {
        $owner = $this->owner($request);
        $this->modules->removeItem($owner, $this->id($request, 'module'), $this->id($request, 'item'));

        return response()->json(['data' => $this->module($this->modules->own($owner, $this->id($request, 'module')), true)]);
    }

    /* Assigning and the mentorship ------------------------------------------------------------- */

    /** What the mentor may still share or assign in one of their open mentorships (N9). */
    public function options(Request $request, string $mentorship): JsonResponse
    {
        $model = $this->work->mentorship($request->user(), $mentorship);
        $user = $request->user();

        return response()->json(['data' => [
            'materials' => $this->library->optionsFor($user, $model)->map(fn (Material $m) => [
                'id' => $m->id, 'title' => $m->title, 'kind' => $m->kind, 'from_organisation' => $m->owner_organisation_id !== null,
            ])->values(),
            'modules' => $this->modules->optionsFor($user, $model)->map(fn (Module $m) => [
                'id' => $m->id, 'title' => $m->title, 'estimated_minutes' => $m->estimated_minutes, 'from_organisation' => $m->owner_organisation_id !== null,
            ])->values(),
        ]]);
    }

    public function forMentorship(Request $request, string $mentorship): JsonResponse
    {
        $model = $this->work->mentorship($request->user(), $mentorship);

        return response()->json(['data' => $this->modules->forMentorship($request->user(), $model)]);
    }

    public function assign(Request $request, string $mentorship): JsonResponse
    {
        $data = $request->validate(['module_id' => ['required', 'uuid']]);
        $this->modules->assign($request->user(), $data['module_id'], $mentorship);

        return $this->mentorship($request, $mentorship, 201);
    }

    public function withdraw(Request $request, string $assignment): JsonResponse
    {
        return $this->mentorship($request, $this->modules->withdraw($request->user(), $assignment));
    }

    public function done(Request $request, string $assignment, string $item): JsonResponse
    {
        $data = $request->validate(['answer' => ['nullable', 'string', 'max:2000'], 'share' => ['sometimes', 'boolean']]);
        [$mentorshipId, $warning] = $this->modules->setItem($request->user(), $assignment, $item, true, $this->plain($data['answer'] ?? null), (bool) ($data['share'] ?? false));

        return $this->mentorship($request, $mentorshipId, 200, $warning);
    }

    public function undone(Request $request, string $assignment, string $item): JsonResponse
    {
        [$mentorshipId] = $this->modules->setItem($request->user(), $assignment, $item, false, null, false);

        return $this->mentorship($request, $mentorshipId);
    }

    public function openResource(Request $request, string $assignment, string $item): JsonResponse
    {
        return response()->json(['data' => $this->modules->openResource($request->user(), $assignment, $item)]);
    }

    /* Helpers -------------------------------------------------------------------------------- */

    /** @return array<string, mixed> */
    private function module(Module $m, bool $full = false): array
    {
        $items = Item::with('material')->where('module_id', $m->id)->whereNull('archived_at')->orderBy('position')->get();
        $row = [
            'id' => $m->id, 'title' => $m->title, 'description' => $m->description, 'objectives' => $m->objectives,
            'estimated_minutes' => $m->estimated_minutes, 'status' => $m->status, 'revision' => $m->revision,
            'published_at' => $m->published_at?->toIso8601ZuluString(), 'updated_at' => $m->updated_at?->toIso8601ZuluString(),
            'item_count' => $items->count(),
            'added_by' => $m->owner_organisation_id !== null ? ($m->created_by ? User::find($m->created_by)?->full_name : null) : null,
            // Content managers see no assignment counts; a mentor sees how many of their mentorships use it.
            'open_assignments' => $m->owner_user_id !== null ? Assignment::where('module_id', $m->id)->whereNull('withdrawn_at')->count() : null,
            'can' => array_values(array_filter([
                $m->status !== Module::ARCHIVED ? 'edit' : null,
                $m->status === Module::DRAFT && $items->isNotEmpty() ? 'publish' : null,
                $m->status !== Module::ARCHIVED ? 'archive' : null,
            ])),
        ];
        if (! $full) {
            return $row;
        }

        return $row + [
            'items' => $items->map(fn (Item $i) => [
                'id' => $i->id, 'position' => $i->position, 'kind' => $i->kind, 'title' => $i->title, 'body' => $i->body, 'required' => $i->required,
                'material' => $i->material === null ? null : ['id' => $i->material->id, 'title' => $i->material->title, 'kind' => $i->material->kind, 'status' => $i->material->status],
            ])->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'objectives' => ['nullable', 'string', 'max:1000'],
            'estimated_minutes' => ['nullable', 'integer', 'min:5', 'max:6000'],
        ];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function details(array $data): array
    {
        return [
            'title' => (string) $this->plain($data['title']),
            'description' => $this->plain($data['description'] ?? null) ?: null,
            'objectives' => $this->plain($data['objectives'] ?? null) ?: null,
            'estimated_minutes' => isset($data['estimated_minutes']) ? (int) $data['estimated_minutes'] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function itemRules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:150'],
            'body' => ['nullable', 'string', 'max:4000'],
            'material_id' => ['nullable', 'uuid'],
            'required' => ['sometimes', 'boolean'],
        ];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function itemDetails(array $data): array
    {
        return array_filter([
            'kind' => $data['kind'] ?? null,
            'title' => (string) $this->plain($data['title']),
            'body' => $this->plain($data['body'] ?? null) ?: null,
            'material_id' => $data['material_id'] ?? null,
            'required' => (bool) ($data['required'] ?? true),
        ], fn ($v) => $v !== null);
    }

    /** The modules' owner: the organisation in the route (content managers), otherwise the mentor. */
    private function owner(Request $request): ContentOwner
    {
        $organisation = $request->route('organisation');

        return $organisation !== null ? $this->organisations->owner($request->user(), (string) $organisation) : ContentOwner::person($request->user());
    }

    private function id(Request $request, string $name): string
    {
        return (string) $request->route($name);
    }

    private function mentorship(Request $request, string $mentorshipId, int $status = 200, ?string $warning = null): JsonResponse
    {
        $mentorship = $this->work->mentorship($request->user(), $mentorshipId);

        return response()->json(['data' => $this->present->mentorship($request->user(), $mentorship), 'online_only_warning' => $warning], $status);
    }

    private function plain(?string $text): ?string
    {
        return $text === null ? null : SaveTalentProfileRequest::plainText($text);
    }
}
