<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMaterial as Material;
use App\Modules\Mentorship\Models\MentorshipMaterialProgress as Progress;
use App\Modules\Mentorship\Models\MentorshipMaterialShare as Share;
use App\Modules\Mentorship\Models\MentorshipMilestone as Milestone;
use App\Modules\Mentorship\Models\MentorshipModule as Module;
use App\Modules\Mentorship\Models\MentorshipModuleAssignment as Assignment;
use App\Modules\Mentorship\Models\MentorshipProgramme as Programme;
use App\Modules\Mentorship\Models\MentorshipProgrammeMilestoneTemplate as Template;
use App\Modules\Mentorship\Models\MentorshipProgrammeResource as Resource;
use App\Modules\Opportunities\Models\OrganisationMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Running a programme, part one (M7.7b, M7_7_PLAN §4.3, D-179):
 *  - P10 resources: managers attach the organisation's published modules and active materials. Every open
 *    programme mentorship receives them as M7.6 assignments and shares, in the transaction of the match and
 *    again when a resource is added later. They are marked with the resource: the mentor cannot withdraw
 *    them, and the managers' removal withdraws them for everyone (`resource_removed`). Progress and answers
 *    stay with the mentee and the mentor (N8); nobody in the organisation reads them.
 *  - P12 suggested milestones: managers write and order templates; the programme mentor adopts one into a goal
 *    of an accepted agreement, where it becomes an ordinary planned milestone the mentee confirms (H23).
 */
class ProgrammeDelivery
{
    public function __construct(private readonly Programmes $programmes, private readonly MentorshipWork $work) {}

    /* Resources (P10) --------------------------------------------------------------------------------- */

    /** @return Collection<int, resource> open resources of the programme */
    public function resources(Programme $programme): Collection
    {
        return Resource::with(['module', 'material'])->where('programme_id', $programme->id)->whereNull('removed_at')->orderBy('added_at')->get();
    }

    /**
     * What a manager may still attach: the organisation's published modules and active materials (a file only
     * once its security check has passed) that are not attached already.
     *
     * @return array{modules: list<array<string, string>>, materials: list<array<string, string>>}
     */
    public function resourceOptions(Programme $programme): array
    {
        $open = Resource::where('programme_id', $programme->id)->whereNull('removed_at');

        return [
            'modules' => Module::where('owner_organisation_id', $programme->organisation_id)->where('status', Module::PUBLISHED)
                ->whereNotIn('id', (clone $open)->whereNotNull('module_id')->select('module_id'))->orderBy('title')->limit(200)->get()
                ->map(fn (Module $m) => ['id' => $m->id, 'title' => $m->title])->values()->all(),
            'materials' => Material::where('owner_organisation_id', $programme->organisation_id)->where('status', Material::ACTIVE)
                ->whereNotIn('id', (clone $open)->whereNotNull('material_id')->select('material_id'))->orderBy('title')->limit(300)->get()
                ->filter(fn (Material $m) => $m->kind === Material::LINK || $m->current()?->document?->isUsable())
                ->map(fn (Material $m) => ['id' => $m->id, 'title' => $m->title, 'kind' => $m->kind])->values()->all(),
        ];
    }

    public function attach(OrganisationMember $actor, string $programmeId, string $kind, string $itemId): Resource
    {
        return DB::transaction(function () use ($actor, $programmeId, $kind, $itemId) {
            $programme = $this->programmes->managed($actor, $programmeId);
            if (! $programme->isRunning() || $programme->status === Programme::SUSPENDED) {
                throw ValidationException::withMessages(['item_id' => 'Resources can be added while the programme is running and not suspended.']);
            }
            if (Resource::where('programme_id', $programme->id)->whereNull('removed_at')->count() >= Resource::MAX_PER_PROGRAMME) {
                throw ValidationException::withMessages(['item_id' => 'A programme can have at most '.Resource::MAX_PER_PROGRAMME.' resources.']);
            }
            $options = $this->resourceOptions($programme)[$kind === 'module' ? 'modules' : 'materials'];
            if (! collect($options)->contains('id', $itemId)) {
                throw ValidationException::withMessages(['item_id' => $kind === 'module'
                    ? 'Choose one of your organisation\'s published modules that is not attached yet.'
                    : 'Choose one of your organisation\'s active library items that is not attached yet.']);
            }
            $resource = Resource::create(['programme_id' => $programme->id, $kind === 'module' ? 'module_id' : 'material_id' => $itemId,
                'added_by' => $actor->user_id, 'added_at' => now()]);
            $this->programmes->event($programme, 'resource', $resource->id, null, 'attached', 'resource_attached', $actor->user);
            foreach (Mentorship::where('programme_id', $programme->id)->whereIn('status', Mentorship::OPEN)->whereNotNull('mentee_id')->lockForUpdate()->get() as $mentorship) {
                $this->give($resource, $mentorship, $actor->user);
            }

            return $resource;
        });
    }

    /** The managers remove a resource: every assignment or share it made is withdrawn at once. */
    public function remove(OrganisationMember $actor, string $programmeId, string $resourceId): void
    {
        DB::transaction(function () use ($actor, $programmeId, $resourceId) {
            $programme = $this->programmes->managed($actor, $programmeId);
            $resource = Resource::whereKey($resourceId)->where('programme_id', $programme->id)->whereNull('removed_at')->lockForUpdate()->first();
            abort_if($resource === null, 404);
            $resource->forceFill(['removed_at' => now(), 'removed_by' => $actor->user_id])->save();
            $withdraw = ['withdrawn_at' => now(), 'withdrawn_by' => $actor->user_id, 'withdraw_kind' => 'resource_removed', 'updated_at' => now()];
            Assignment::where('programme_resource_id', $resource->id)->whereNull('withdrawn_at')->update($withdraw);
            Share::where('programme_resource_id', $resource->id)->whereNull('withdrawn_at')->update($withdraw);
            $this->programmes->event($programme, 'resource', $resource->id, 'attached', 'removed', 'resource_removed', $actor->user);
        });
    }

    /** A programme mentorship has started (P5): it receives the programme's resources in the same transaction. */
    public function applyTo(Mentorship $mentorship, ?User $actor): void
    {
        if ($mentorship->programme_id === null || $mentorship->mentee_id === null) {
            return;
        }
        foreach (Resource::where('programme_id', $mentorship->programme_id)->whereNull('removed_at')->orderBy('added_at')->get() as $resource) {
            $this->give($resource, $mentorship, $actor);
        }
    }

    /** One resource into one mentorship, unless the item is no longer usable or is already open there. */
    private function give(Resource $resource, Mentorship $mentorship, ?User $actor): void
    {
        if ($resource->module_id !== null) {
            $module = Module::find($resource->module_id);
            if ($module === null || $module->status !== Module::PUBLISHED
                || Assignment::where('module_id', $module->id)->where('mentorship_id', $mentorship->id)->whereNull('withdrawn_at')->exists()) {
                return;
            }
            Assignment::create(['module_id' => $module->id, 'mentorship_id' => $mentorship->id, 'assigned_by' => $actor?->id, 'assigned_at' => now(),
                'programme_resource_id' => $resource->id]);
            $this->work->mentorshipEvent($mentorship, $actor, 'module_assigned', mb_substr($module->title, 0, 200), ['module_id' => $module->id, 'programme_resource_id' => $resource->id]);

            return;
        }
        $material = Material::find($resource->material_id);
        if ($material === null || $material->status !== Material::ACTIVE || $material->isHidden() || ($material->kind === Material::FILE && ! $material->current()?->document?->isUsable())
            || Share::where('material_id', $material->id)->where('mentorship_id', $mentorship->id)->whereNull('withdrawn_at')->exists()) {
            return;
        }
        $share = Share::create(['material_id' => $material->id, 'mentorship_id' => $mentorship->id, 'shared_by' => $actor?->id, 'shared_at' => now(),
            'programme_resource_id' => $resource->id]);
        Progress::create(['share_id' => $share->id, 'mentee_id' => $mentorship->mentee_id]);
        $this->work->mentorshipEvent($mentorship, $actor, 'material_shared', mb_substr($material->title, 0, 200), ['material_id' => $material->id, 'programme_resource_id' => $resource->id]);
    }

    /** Before the organisation is deleted: links to its resources are cleared first, so cascades never meet on one row. */
    public static function clearForOrganisation(string $organisationId): void
    {
        $resources = Resource::whereIn('programme_id', Programme::where('organisation_id', $organisationId)->select('id'))->select('id');
        Assignment::whereIn('programme_resource_id', $resources)->update(['programme_resource_id' => null]);
        Share::whereIn('programme_resource_id', (clone $resources))->update(['programme_resource_id' => null]);
        Resource::whereIn('programme_id', Programme::where('organisation_id', $organisationId)->select('id'))->delete();
    }

    /* Suggested milestones (P12) ------------------------------------------------------------------------ */

    /** @return Collection<int, Template> */
    public function templates(Programme $programme): Collection
    {
        return Template::where('programme_id', $programme->id)->whereNull('archived_at')->orderBy('position')->orderBy('created_at')->get();
    }

    /** @param array{title: string, done_means?: ?string, suggested_week?: ?int} $data */
    public function saveTemplate(OrganisationMember $actor, string $programmeId, ?string $templateId, array $data): Template
    {
        return DB::transaction(function () use ($actor, $programmeId, $templateId, $data) {
            $programme = $this->programmes->managed($actor, $programmeId);
            if (! $programme->isRunning()) {
                throw ValidationException::withMessages(['title' => 'A completed or archived programme cannot change.']);
            }
            $fields = ['title' => trim($data['title']), 'done_means' => ($data['done_means'] ?? null) ?: null, 'suggested_week' => $data['suggested_week'] ?? null];
            if ($templateId !== null) {
                $template = Template::whereKey($templateId)->where('programme_id', $programme->id)->whereNull('archived_at')->lockForUpdate()->first();
                abort_if($template === null, 404);
                $template->forceFill($fields)->save();
                $this->programmes->event($programme, 'template', $template->id, 'active', 'active', 'template_updated', $actor->user);

                return $template;
            }
            $count = Template::where('programme_id', $programme->id)->whereNull('archived_at')->count();
            if ($count >= Template::MAX_PER_PROGRAMME) {
                throw ValidationException::withMessages(['title' => 'A programme can suggest at most '.Template::MAX_PER_PROGRAMME.' milestones.']);
            }
            $template = Template::create($fields + ['programme_id' => $programme->id, 'position' => (int) Template::where('programme_id', $programme->id)->max('position') + 1,
                'created_by' => $actor->user_id]);
            $this->programmes->event($programme, 'template', $template->id, null, 'active', 'template_created', $actor->user);

            return $template;
        });
    }

    /** Archived templates are no longer suggested; milestones adopted from them stay as they are. */
    public function archiveTemplate(OrganisationMember $actor, string $programmeId, string $templateId): void
    {
        DB::transaction(function () use ($actor, $programmeId, $templateId) {
            $programme = $this->programmes->managed($actor, $programmeId);
            $template = Template::whereKey($templateId)->where('programme_id', $programme->id)->whereNull('archived_at')->lockForUpdate()->first();
            abort_if($template === null, 404);
            $template->forceFill(['archived_at' => now()])->save();
            $this->programmes->event($programme, 'template', $template->id, 'active', 'archived', 'template_archived', $actor->user);
        });
    }

    public function moveTemplate(OrganisationMember $actor, string $programmeId, string $templateId, string $direction): void
    {
        DB::transaction(function () use ($actor, $programmeId, $templateId, $direction) {
            $programme = $this->programmes->managed($actor, $programmeId);
            $template = Template::whereKey($templateId)->where('programme_id', $programme->id)->whereNull('archived_at')->lockForUpdate()->first();
            abort_if($template === null, 404);
            $neighbour = Template::where('programme_id', $programme->id)->whereNull('archived_at')
                ->where('position', $direction === 'up' ? '<' : '>', $template->position)->orderBy('position', $direction === 'up' ? 'desc' : 'asc')->lockForUpdate()->first();
            if ($neighbour === null) {
                return;
            }
            [$a, $b] = [$template->position, $neighbour->position];
            $template->forceFill(['position' => $b])->save();
            $neighbour->forceFill(['position' => $a])->save();
        });
    }

    /**
     * The programme mentor adopts a template into a goal of the mentorship's accepted agreement. It becomes a
     * planned milestone they can change; its due date is the suggested week counted from the mentorship's start
     * (none if that day has passed). One adoption per template and mentorship while it is not dropped.
     */
    public function adopt(User $mentor, string $goalId, string $templateId): Milestone
    {
        return DB::transaction(function () use ($mentor, $goalId, $templateId) {
            $goal = MentorshipGoal::whereKey($goalId)->lockForUpdate()->first();
            abort_if($goal === null, 404);
            $mentorship = $this->work->openMentorship($mentor, $goal->mentorship_id, true);
            if (! $this->work->isMentor($mentorship, $mentor)) {
                throw ValidationException::withMessages(['template_id' => 'Only the mentor adopts a suggested milestone. You can suggest one instead.']);
            }
            $template = $mentorship->programme_id === null ? null
                : Template::whereKey($templateId)->where('programme_id', $mentorship->programme_id)->whereNull('archived_at')->first();
            if ($template === null) {
                throw ValidationException::withMessages(['template_id' => 'Choose one of the programme\'s suggested milestones.']);
            }
            if ($goal->status !== MentorshipGoal::ACTIVE) {
                throw ValidationException::withMessages(['goal' => 'This goal has been dropped.']);
            }
            if (Milestone::where('mentorship_id', $mentorship->id)->where('template_id', $template->id)->where('status', '<>', Milestone::DROPPED)->exists()) {
                throw ValidationException::withMessages(['template_id' => 'This suggested milestone is already in your plan.']);
            }
            $count = Milestone::where('goal_id', $goal->id)->where('status', '<>', Milestone::DROPPED)->count();
            if ($count >= Milestone::MAX_PER_GOAL) {
                throw ValidationException::withMessages(['goal' => 'A goal can have at most '.Milestone::MAX_PER_GOAL.' milestones.']);
            }
            $due = null;
            if ($template->suggested_week !== null) {
                $day = CarbonImmutable::instance($mentorship->started_at)->setTimezone(Programmes::ZONE)->startOfDay()->addWeeks($template->suggested_week);
                $due = $day->isFuture() ? $day->toDateString() : null;
            }
            $milestone = Milestone::create([
                'mentorship_id' => $mentorship->id, 'goal_id' => $goal->id, 'title' => $template->title, 'done_means' => $template->done_means,
                'due_on' => $due, 'status' => Milestone::PLANNED, 'created_by' => $mentor->id, 'position' => $count, 'template_id' => $template->id,
            ]);
            $this->work->milestoneEvent($milestone, $mentor, 'adopted', null);

            return $milestone;
        });
    }
}
