<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipMaterial as Material;
use App\Modules\Mentorship\Models\MentorshipModule as Module;
use App\Modules\Mentorship\Models\MentorshipModuleAssignment as Assignment;
use App\Modules\Mentorship\Models\MentorshipModuleItem as Item;
use App\Modules\Mentorship\Models\MentorshipModuleItemProgress as ItemProgress;
use App\Modules\Mentorship\Support\ContentOwner;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Modules (M7.6b, M7_6_PLAN §4.3, D-170, N6 to N9, N11): ordered items owned by a mentor or an organisation,
 * from draft to published to archived. A change to a published module raises its revision; its items are then
 * archived, never deleted, so progress keeps its meaning. A mentor assigns their own published modules, or an
 * organisation's in mentorships that came through it while affiliated (N9). The mentee marks items done and
 * answers reflection questions, sharing each answer only by choice (N8). Completing a module records taking
 * part; it is not a qualification and has no score.
 */
class Modules
{
    public const DISCLAIMER = 'Completing a module records that you took part. It is not a qualification or an assessment of your skills.';

    public function __construct(
        private readonly MentorshipWork $work,
        private readonly WorkNotices $notices,
        private readonly Library $library,
    ) {}

    /** @return Collection<int, Module> */
    public function list(ContentOwner $owner): Collection
    {
        return $owner->scope(Module::query())->orderByRaw("CASE status WHEN 'draft' THEN 0 WHEN 'published' THEN 1 ELSE 2 END")->orderByDesc('updated_at')->get();
    }

    public function own(ContentOwner $owner, string $moduleId, bool $lock = false): Module
    {
        $query = $owner->scope(Module::whereKey($moduleId));
        $module = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($module === null, 404);

        return $module;
    }

    /** @param array<string, mixed> $data @return array{0: Module, 1: ?string} */
    public function create(ContentOwner $owner, array $data): array
    {
        if ($owner->scope(Module::query())->count() >= Module::MAX_PER_OWNER) {
            throw ValidationException::withMessages(['title' => 'You can keep at most '.Module::MAX_PER_OWNER.' modules. Archive some first.']);
        }
        $module = Module::create($owner->columns() + $this->details($data) + ['status' => Module::DRAFT, 'revision' => 1]);

        return [$module, $this->warning($data)];
    }

    /** @param array<string, mixed> $data @return array{0: Module, 1: ?string} */
    public function update(ContentOwner $owner, string $moduleId, array $data): array
    {
        $module = DB::transaction(function () use ($owner, $moduleId, $data) {
            $module = $this->editable($owner, $moduleId);
            $module->forceFill($this->details($data))->save();
            $this->changed($module);

            return $module;
        });

        return [$module, $this->warning($data)];
    }

    public function publish(ContentOwner $owner, string $moduleId): Module
    {
        return DB::transaction(function () use ($owner, $moduleId) {
            $module = $this->own($owner, $moduleId, true);
            if ($module->status !== Module::DRAFT) {
                throw ValidationException::withMessages(['module' => 'Only a draft module can be published.']);
            }
            if (! Item::where('module_id', $module->id)->whereNull('archived_at')->exists()) {
                throw ValidationException::withMessages(['module' => 'Add at least one item before publishing.']);
            }
            $module->forceFill(['status' => Module::PUBLISHED, 'published_at' => now()])->save();

            return $module;
        });
    }

    /** Archived: no new assignments; mentees already working through it keep it. */
    public function archive(ContentOwner $owner, string $moduleId): Module
    {
        $module = $this->own($owner, $moduleId);
        $module->forceFill(['status' => Module::ARCHIVED, 'published_at' => $module->published_at ?? now()])->save();

        return $module;
    }

    /** @param array<string, mixed> $data @return array{0: Item, 1: ?string} */
    public function addItem(ContentOwner $owner, string $moduleId, array $data): array
    {
        $item = DB::transaction(function () use ($owner, $moduleId, $data) {
            $module = $this->editable($owner, $moduleId);
            if (Item::where('module_id', $module->id)->whereNull('archived_at')->count() >= Module::MAX_ITEMS) {
                throw ValidationException::withMessages(['title' => 'A module can have at most '.Module::MAX_ITEMS.' items.']);
            }
            $item = Item::create(['module_id' => $module->id, 'position' => (int) Item::where('module_id', $module->id)->max('position') + 1]
                + $this->itemDetails($owner, $data));
            $this->changed($module);

            return $item;
        });

        return [$item, $this->work->onlineOnlyWarning($data['title'] ?? null, $data['body'] ?? null)];
    }

    /** @param array<string, mixed> $data @return array{0: Item, 1: ?string} */
    public function updateItem(ContentOwner $owner, string $moduleId, string $itemId, array $data): array
    {
        $item = DB::transaction(function () use ($owner, $moduleId, $itemId, $data) {
            $module = $this->editable($owner, $moduleId);
            $item = $this->item($module, $itemId);
            $details = $this->itemDetails($owner, $data + ['kind' => $item->kind]);
            unset($details['kind']);
            $item->forceFill($details)->save();
            $this->changed($module);

            return $item;
        });

        return [$item, $this->work->onlineOnlyWarning($data['title'] ?? null, $data['body'] ?? null)];
    }

    /** Moves an item one place up or down among the module's current items. */
    public function moveItem(ContentOwner $owner, string $moduleId, string $itemId, string $direction): void
    {
        DB::transaction(function () use ($owner, $moduleId, $itemId, $direction) {
            $module = $this->editable($owner, $moduleId);
            $item = $this->item($module, $itemId);
            $neighbour = Item::where('module_id', $module->id)->whereNull('archived_at')
                ->where('position', $direction === 'up' ? '<' : '>', $item->position)
                ->orderBy('position', $direction === 'up' ? 'desc' : 'asc')->first();
            if ($neighbour === null) {
                return;
            }
            [$a, $b] = [$item->position, $neighbour->position];
            $item->forceFill(['position' => $b])->save();
            $neighbour->forceFill(['position' => $a])->save();
            $this->changed($module);
        });
    }

    /** A draft's item is deleted; a published module's item is archived, keeping any progress on it. */
    public function removeItem(ContentOwner $owner, string $moduleId, string $itemId): void
    {
        DB::transaction(function () use ($owner, $moduleId, $itemId) {
            $module = $this->editable($owner, $moduleId);
            $item = $this->item($module, $itemId);
            if ($module->wasPublished()) {
                $item->forceFill(['archived_at' => now()])->save();
            } else {
                $item->delete();
            }
            $this->changed($module);
        });
    }

    /* Assigning --------------------------------------------------------------------------------------- */

    /** A published module this mentor may assign: their own, or an organisation's they are affiliated with (N9). */
    public function assignable(User $mentor, string $moduleId, bool $lock = false): Module
    {
        $query = Module::whereKey($moduleId)->where(fn ($q) => $q->where('owner_user_id', $mentor->id)
            ->orWhereIn('owner_organisation_id', Library::affiliatedOrganisations($mentor->id)));
        $module = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($module === null, 404);

        return $module;
    }

    public function assign(User $mentor, string $moduleId, string $mentorshipId): Assignment
    {
        try {
            [$assignment, $module, $mentorship] = DB::transaction(function () use ($mentor, $moduleId, $mentorshipId) {
                $module = $this->assignable($mentor, $moduleId);
                if ($module->status !== Module::PUBLISHED) {
                    throw ValidationException::withMessages(['module' => 'Only a published module can be assigned.']);
                }
                $mentorship = Mentorship::with('mentee')->whereKey($mentorshipId)->where('mentor_id', $mentor->id)
                    ->whereIn('status', Mentorship::OPEN)->whereNotNull('mentee_id')->lockForUpdate()->first();
                if ($mentorship === null || ($module->owner_organisation_id !== null && $mentorship->organisation_id !== $module->owner_organisation_id)) {
                    throw ValidationException::withMessages(['mentorship_id' => $module->owner_organisation_id !== null
                        ? 'An organisation\'s modules can be assigned only in your active or paused mentorships that came through that organisation.'
                        : 'Choose one of your own active or paused mentorships.']);
                }
                if (Assignment::where('module_id', $module->id)->where('mentorship_id', $mentorship->id)->whereNull('withdrawn_at')->exists()) {
                    throw ValidationException::withMessages(['module' => 'This module is already assigned in this mentorship.']);
                }
                $assignment = Assignment::create(['module_id' => $module->id, 'mentorship_id' => $mentorship->id, 'assigned_by' => $mentor->id, 'assigned_at' => now()]);
                $this->work->mentorshipEvent($mentorship, $mentor, 'module_assigned', mb_substr($module->title, 0, 200), ['module_id' => $module->id]);

                return [$assignment, $module, $mentorship];
            });
        } catch (UniqueConstraintViolationException) {
            // Two assignments at once: the one-open-assignment index keeps only the first.
            throw ValidationException::withMessages(['module' => 'This module is already assigned in this mentorship.']);
        }
        $this->notices->moduleAssigned($mentorship, $module->title, $mentor, $mentorship->mentee);

        return $assignment;
    }

    /** The mentor withdraws an assignment; the mentee loses access at once. Returns the mentorship id. */
    public function withdraw(User $mentor, string $assignmentId): string
    {
        return DB::transaction(function () use ($mentor, $assignmentId) {
            $assignment = Assignment::whereKey($assignmentId)->whereIn('mentorship_id', Mentorship::where('mentor_id', $mentor->id)->select('id'))->lockForUpdate()->first();
            abort_if($assignment === null, 404);
            if ($assignment->programme_resource_id !== null && $assignment->withdrawn_at === null) {
                throw ValidationException::withMessages(['module' => 'This module comes from the programme. Only its managers can remove it.']);
            }
            if ($assignment->withdrawn_at === null) {
                $assignment->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $mentor->id, 'withdraw_kind' => 'withdrawn'])->save();
                $this->work->mentorshipEvent(Mentorship::findOrFail($assignment->mentorship_id), $mentor, 'module_withdrawn', null, ['module_id' => $assignment->module_id]);
            }

            return $assignment->mentorship_id;
        });
    }

    /** N6: open assignments end with the mentorship, in its transaction. */
    public function endForMentorship(Mentorship $mentorship, ?User $actor): void
    {
        Assignment::where('mentorship_id', $mentorship->id)->whereNull('withdrawn_at')
            ->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor?->id, 'withdraw_kind' => 'mentorship_ended', 'updated_at' => now()]);
    }

    /* The mentee's work ------------------------------------------------------------------------------- */

    /**
     * The mentee marks an item done (with an answer for a reflection question, shared only if they choose) or
     * not done. Returns [mentorship id, online-only warning].
     *
     * @return array{0: string, 1: ?string}
     */
    public function setItem(User $mentee, string $assignmentId, string $itemId, bool $done, ?string $answer, bool $share): array
    {
        return DB::transaction(function () use ($mentee, $assignmentId, $itemId, $done, $answer, $share) {
            [$assignment, $item, $mentorship] = $this->assignedItem($mentee, $assignmentId, $itemId);
            if ($mentorship->mentee_id !== $mentee->id || ! $assignment->isOpen() || ! $mentorship->isOpen() || $item->archived_at !== null) {
                throw ValidationException::withMessages(['item' => 'Only the mentee works through an assigned module, while it is available.']);
            }
            $answer = $answer !== null && trim($answer) !== '' ? trim($answer) : null;
            if ($done && $item->kind === 'reflection' && $answer === null) {
                throw ValidationException::withMessages(['answer' => 'Write your answer to mark this question done.']);
            }
            $row = ItemProgress::firstOrNew(['assignment_id' => $assignment->id, 'item_id' => $item->id], ['mentee_id' => $mentee->id]);
            if ($done) {
                $shared = $item->kind === 'reflection' && $share;
                $row->forceFill([
                    'done_at' => $row->done_at ?? now(),
                    'answer' => $item->kind === 'reflection' ? $answer : null,
                    'answer_shared' => $shared,
                    'shared_at' => $shared ? ($row->answer_shared ? $row->shared_at : now()) : null,
                ])->save();
            } elseif ($row->exists) {
                $row->forceFill(['done_at' => null])->save();
            }

            return [$mentorship->id, $item->kind === 'reflection' && $done ? $this->work->onlineOnlyWarning($answer) : null];
        });
    }

    /** Opens a resource item's library item for a participant of an open assignment. @return array{url: string, expires_at: ?string} */
    public function openResource(User $user, string $assignmentId, string $itemId): array
    {
        [$assignment, $item, $mentorship] = $this->assignedItem($user, $assignmentId, $itemId);
        abort_unless($assignment->isOpen() && $mentorship->isOpen() && $item->archived_at === null && $item->material_id !== null, 404);
        $material = Material::findOrFail($item->material_id);

        return $this->library->openCurrent($user, $material, 'module_resource');
    }

    /* Views ------------------------------------------------------------------------------------------- */

    /**
     * Assigned modules as one participant sees them: the mentee sees their own answers; the mentor sees done
     * items and only the answers the mentee shared (N8).
     *
     * @return list<array<string, mixed>>
     */
    public function forMentorship(User $viewer, Mentorship $mentorship): array
    {
        $asMentee = $mentorship->mentee_id === $viewer->id;
        $assignments = Assignment::with('module')->where('mentorship_id', $mentorship->id)->orderByDesc('assigned_at')->orderByDesc('id')->limit(50)->get();

        return $assignments->map(function (Assignment $a) use ($asMentee, $mentorship) {
            $available = $a->isOpen() && $mentorship->isOpen() && $a->module !== null;
            $progress = ItemProgress::where('assignment_id', $a->id)->get()->keyBy('item_id');
            $items = Item::with('material')->where('module_id', $a->module_id)
                ->where(fn ($q) => $q->whereNull('archived_at')->orWhereIn('id', $progress->keys()))->orderBy('position')->get();
            $required = $items->filter(fn (Item $i) => $i->required && $i->archived_at === null);
            $done = $required->filter(fn (Item $i) => $progress->get($i->id)?->done_at !== null)->count();

            return [
                'id' => $a->id,
                'available' => $available,
                'title' => $a->module?->title ?? 'Deleted module',
                'description' => $a->module?->description,
                'objectives' => $a->module?->objectives,
                'estimated_minutes' => $a->module?->estimated_minutes,
                'from_organisation' => $a->module?->owner_organisation_id !== null,
                'from_programme' => $a->programme_resource_id !== null,
                'assigned_at' => $a->assigned_at->toIso8601ZuluString(),
                'withdrawn' => ! $a->isOpen(),
                'progress' => ['done' => $done, 'required' => $required->count()],
                'complete' => $required->count() > 0 && $done === $required->count(),
                'items' => $items->map(function (Item $i) use ($progress, $asMentee, $available) {
                    $p = $progress->get($i->id);
                    $open = $available && $i->archived_at === null;

                    return [
                        'id' => $i->id, 'kind' => $i->kind, 'title' => $i->title, 'body' => $available ? $i->body : null, 'required' => $i->required,
                        'archived' => $i->archived_at !== null,
                        'material' => $i->material === null ? null : ['title' => $i->material->title, 'kind' => $i->material->kind],
                        'done_at' => $p?->done_at?->toIso8601ZuluString(),
                        'answer' => $asMentee || $p?->answer_shared ? $p?->answer : null,
                        'answer_shared' => (bool) $p?->answer_shared,
                        'can' => array_values(array_filter([
                            $open && $i->material_id !== null ? 'open' : null,
                            $open && $asMentee ? ($p?->done_at ? 'undone' : 'done') : null,
                        ])),
                    ];
                })->values()->all(),
                'can' => array_values(array_filter([! $asMentee && $a->isOpen() && $mentorship->isOpen() && $a->programme_resource_id === null ? 'withdraw' : null])),
            ];
        })->values()->all();
    }

    /**
     * The modules the mentor of an open mentorship may still assign there: their own published modules and,
     * for a mentorship that came through an organisation they are affiliated with, that organisation's (N9).
     *
     * @return Collection<int, Module>
     */
    public function optionsFor(User $mentor, Mentorship $mentorship): Collection
    {
        if ($mentorship->mentor_id !== $mentor->id || ! $mentorship->isOpen()) {
            return collect();
        }
        $orgId = $mentorship->organisation_id !== null
            && MentorAffiliation::where('user_id', $mentor->id)->where('organisation_id', $mentorship->organisation_id)->where('status', MentorAffiliation::ACTIVE)->exists()
            ? $mentorship->organisation_id : null;

        return Module::where('status', Module::PUBLISHED)
            ->where(fn ($q) => $q->where('owner_user_id', $mentor->id)->when($orgId !== null, fn ($o) => $o->orWhere('owner_organisation_id', $orgId)))
            ->whereNotIn('id', Assignment::where('mentorship_id', $mentorship->id)->whereNull('withdrawn_at')->select('module_id'))
            ->orderBy('title')->limit(200)->get();
    }

    /* Helpers ----------------------------------------------------------------------------------------- */

    /** @return array{0: Assignment, 1: Item, 2: Mentorship} */
    private function assignedItem(User $user, string $assignmentId, string $itemId): array
    {
        $assignment = Assignment::find($assignmentId);
        abort_if($assignment === null, 404);
        $mentorship = $this->work->mentorship($user, $assignment->mentorship_id);
        $item = Item::whereKey($itemId)->where('module_id', $assignment->module_id)->first();
        abort_if($item === null, 404);

        return [$assignment, $item, $mentorship];
    }

    private function editable(ContentOwner $owner, string $moduleId): Module
    {
        $module = $this->own($owner, $moduleId, true);
        if ($module->status === Module::ARCHIVED) {
            throw ValidationException::withMessages(['module' => 'An archived module cannot be changed.']);
        }

        return $module;
    }

    private function item(Module $module, string $itemId): Item
    {
        $item = Item::whereKey($itemId)->where('module_id', $module->id)->whereNull('archived_at')->lockForUpdate()->first();
        abort_if($item === null, 404);

        return $item;
    }

    /** A change to a published module raises its revision. */
    private function changed(Module $module): void
    {
        if ($module->status === Module::PUBLISHED) {
            $module->forceFill(['revision' => $module->revision + 1])->save();
        } else {
            $module->touch();
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function details(array $data): array
    {
        return [
            'title' => trim((string) $data['title']),
            'description' => $data['description'] ?? null,
            'objectives' => $data['objectives'] ?? null,
            'estimated_minutes' => $data['estimated_minutes'] ?? null,
        ];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function itemDetails(ContentOwner $owner, array $data): array
    {
        $materialId = null;
        if ($data['kind'] === 'resource') {
            $material = isset($data['material_id']) ? $owner->scope(Material::whereKey($data['material_id']))->first() : null;
            if ($material === null || $material->status !== Material::ACTIVE || $material->isHidden()) {
                throw ValidationException::withMessages(['material_id' => 'Choose an active item from the same library.']);
            }
            $materialId = $material->id;
        }

        return [
            'kind' => $data['kind'], 'title' => trim((string) $data['title']), 'body' => $data['body'] ?? null,
            'material_id' => $materialId, 'required' => (bool) ($data['required'] ?? true),
        ];
    }

    /** @param array<string, mixed> $data */
    private function warning(array $data): ?string
    {
        return $this->work->onlineOnlyWarning($data['title'] ?? null, $data['description'] ?? null, $data['objectives'] ?? null);
    }
}
