<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipMaterial as Material;
use App\Modules\Mentorship\Models\MentorshipMaterialProgress as Progress;
use App\Modules\Mentorship\Models\MentorshipMaterialShare as Share;
use App\Modules\Mentorship\Models\MentorshipMaterialVersion as Version;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use App\Modules\Mentorship\Models\MentorshipModuleItem;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Services\Library;
use App\Modules\Mentorship\Services\MentorshipFiles;
use App\Modules\Mentorship\Services\MentorshipWork;
use App\Modules\Mentorship\Services\MilestoneEvidence;
use App\Modules\Mentorship\Services\OrganisationLibrary;
use App\Modules\Mentorship\Services\WorkPresenter;
use App\Modules\Mentorship\Support\ContentOwner;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M7.6a "Personal library" (M7_6_PLAN §4.2 to §4.4, D-170): a mentor's materials, sharing with their own
 * mentees, the mentee's opened and done, milestone evidence, and the signed file route for all of them.
 * M7.6b: the same library handlers serve an organisation's library under the Employer workspace, for members
 * with the content manager key; ids are read from the route by name so both route shapes work.
 */
class MentorshipLibraryController extends Controller
{
    public function __construct(
        private readonly Library $library,
        private readonly MilestoneEvidence $evidence,
        private readonly MentorshipFiles $files,
        private readonly MentorshipWork $work,
        private readonly WorkPresenter $present,
        private readonly DocumentService $documents,
        private readonly OrganisationLibrary $organisations,
    ) {}

    /* The mentor's library ------------------------------------------------------------------- */

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $owner = $this->owner($request);
        $materials = $this->library->list($owner);
        if ($owner->isOrganisation()) {
            return response()->json([
                'data' => $materials->map(fn (Material $m) => $this->material($m, $owner))->values(),
                'meta' => ['quota' => $this->documents->organisationQuota($owner->organisation->id), 'max_items' => Material::MAX_PER_OWNER, 'mentorships' => []],
            ]);
        }

        return response()->json([
            'data' => $materials->map(fn (Material $m) => $this->material($m, $owner))->values(),
            'meta' => [
                'quota' => $this->documents->quota($user),
                'max_items' => Material::MAX_PER_OWNER,
                // The mentees this mentor may share with (N5): active or paused mentorships only.
                'mentorships' => Mentorship::with('mentee')->where('mentor_id', $user->id)->whereIn('status', Mentorship::OPEN)
                    ->whereNotNull('mentee_id')->orderBy('started_at')->get()
                    ->map(fn (Mentorship $m) => ['id' => $m->id, 'mentee_name' => $m->mentee?->full_name, 'status' => $m->status])->values(),
            ],
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        $owner = $this->owner($request);

        return response()->json(['data' => $this->material($this->library->own($owner, $this->materialId($request)), $owner, true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->detailRules() + [
            'kind' => ['required', Rule::in([Material::FILE, Material::LINK])],
            'file' => ['required_if:kind,file', 'nullable', 'file', 'max:'.intdiv((int) config('documents.max_file_bytes'), 1024)],
            'url' => ['required_if:kind,link', 'nullable', 'string', 'max:500'],
        ], ['file.max' => 'The file must be 5 MB or smaller.']);
        $owner = $this->owner($request);
        [$material, $warning] = $this->library->create($owner, $this->details($data) + ['kind' => $data['kind'], 'url' => $data['url'] ?? null],
            $data['kind'] === Material::FILE ? $request->file('file') : null);

        return response()->json(['data' => $this->material($material->fresh(), $owner, true), 'online_only_warning' => $warning], 201);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate($this->detailRules());
        $owner = $this->owner($request);
        [$model, $warning] = $this->library->update($owner, $this->materialId($request), $this->details($data));

        return response()->json(['data' => $this->material($model, $owner, true), 'online_only_warning' => $warning]);
    }

    public function addVersion(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => ['nullable', 'file', 'max:'.intdiv((int) config('documents.max_file_bytes'), 1024)],
            'url' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['file.max' => 'The file must be 5 MB or smaller.']);
        $owner = $this->owner($request);
        $model = $this->library->addVersion($owner, $this->materialId($request), $request->file('file'), $data['url'] ?? null, $this->plain($data['note'] ?? null));

        return response()->json(['data' => $this->material($model, $owner, true)], 201);
    }

    public function archive(Request $request): JsonResponse
    {
        $owner = $this->owner($request);

        return response()->json(['data' => $this->material($this->library->setArchived($owner, $this->materialId($request), true), $owner, true)]);
    }

    public function restore(Request $request): JsonResponse
    {
        $owner = $this->owner($request);

        return response()->json(['data' => $this->material($this->library->setArchived($owner, $this->materialId($request), false), $owner, true)]);
    }

    public function destroy(Request $request): Response
    {
        $this->library->delete($this->owner($request), $this->materialId($request));

        return response()->noContent();
    }

    public function share(Request $request, string $material): JsonResponse
    {
        $data = $request->validate(['mentorship_ids' => ['required', 'array', 'min:1', 'max:50'], 'mentorship_ids.*' => ['uuid', 'distinct']]);
        $this->library->share($request->user(), $material, $data['mentorship_ids']);
        $model = $this->library->shareable($request->user(), $material);
        $owner = ContentOwner::person($request->user());

        return response()->json(['data' => $model->owner_user_id === $request->user()->id ? $this->material($model, $owner, true) : ['id' => $model->id, 'title' => $model->title]]);
    }

    public function openOwn(Request $request): JsonResponse
    {
        $data = $request->validate(['version' => ['nullable', 'integer', 'min:1']]);

        return response()->json(['data' => $this->library->openOwn($this->owner($request), $this->materialId($request), isset($data['version']) ? (int) $data['version'] : null)]);
    }

    /* Shares, seen from the mentorship --------------------------------------------------------- */

    public function withdraw(Request $request, string $share): JsonResponse
    {
        return $this->mentorship($request, $this->library->withdraw($request->user(), $share));
    }

    public function openShare(Request $request, string $share): JsonResponse
    {
        return response()->json(['data' => $this->library->open($request->user(), $share)]);
    }

    public function forMentorship(Request $request, string $mentorship): JsonResponse
    {
        $model = $this->work->mentorship($request->user(), $mentorship);

        return response()->json(['data' => $this->library->forMentorship($request->user(), $model)]);
    }

    public function done(Request $request, string $share): JsonResponse
    {
        return $this->mentorship($request, $this->library->setDone($request->user(), $share, true));
    }

    public function undone(Request $request, string $share): JsonResponse
    {
        return $this->mentorship($request, $this->library->setDone($request->user(), $share, false));
    }

    /* Milestone evidence ------------------------------------------------------------------------ */

    public function addEvidence(Request $request, string $milestone): JsonResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'min:2', 'max:150'],
            'file' => ['nullable', 'file', 'max:'.intdiv((int) config('documents.max_file_bytes'), 1024)],
            'url' => ['nullable', 'string', 'max:500'],
        ], ['file.max' => 'The file must be 5 MB or smaller.']);
        $evidence = $this->evidence->add($request->user(), $milestone, (string) $this->plain($data['label']), $request->file('file'), $data['url'] ?? null);

        return $this->mentorship($request, (string) MentorshipMilestone::whereKey($evidence->milestone_id)->value('mentorship_id'), 201);
    }

    public function removeEvidence(Request $request, string $milestone, string $evidence): JsonResponse
    {
        return $this->mentorship($request, $this->evidence->remove($request->user(), $milestone, $evidence));
    }

    public function openEvidence(Request $request, string $milestone, string $evidence): JsonResponse
    {
        return response()->json(['data' => $this->evidence->open($request->user(), $milestone, $evidence)]);
    }

    /* The file itself ------------------------------------------------------------------------- */

    /**
     * Streams a mentorship file. Reached only through a signed 5-minute link and with a session; who may read
     * it is checked again here, so a withdrawn share or an ended mentorship stops a link already issued.
     */
    public function content(Request $request, string $document): StreamedResponse
    {
        $model = Document::find($document);
        abort_if($model === null || ! $this->files->mayRead($request->user(), $model), 404);

        return $this->documents->contentResponse($model);
    }

    /* Helpers -------------------------------------------------------------------------------- */

    /** @return array<string, mixed> */
    private function material(Material $m, ContentOwner $owner, bool $full = false): array
    {
        $org = $owner->isOrganisation();
        $current = Version::with('document')->where('material_id', $m->id)->where('version', $m->version)->first();
        $shares = $org ? collect() : Share::with('material')->where('material_id', $m->id)->whereNull('withdrawn_at')->get();
        $kept = $shares->isNotEmpty() || Share::where('material_id', $m->id)->exists() || MentorshipModuleItem::where('material_id', $m->id)->exists();
        $row = [
            'id' => $m->id, 'kind' => $m->kind, 'title' => $m->title, 'description' => $m->description,
            'topic_id' => $m->topic_id, 'topic' => $m->topic_id ? MentorTopic::whereKey($m->topic_id)->value('name') : null,
            'usage' => $m->usage, 'licence' => $m->licence, 'status' => $m->status, 'version' => $m->version,
            // M7.9a (T7): hidden by moderation, with the reason the owner sees.
            'hidden' => $m->isHidden(), 'hidden_reason' => $m->hidden_reason,
            'file' => $current?->document ? $this->file($current->document) : null,
            'url' => $current?->url,
            'open_shares' => $org ? null : $shares->count(),
            // M7.6b: content managers see who added each organisation item, never shares to mentees.
            'added_by' => $org ? ($m->created_by ? User::find($m->created_by)?->full_name : null) : null,
            'updated_at' => $m->updated_at?->toIso8601ZuluString(),
            'can' => array_values(array_filter([
                'edit',
                $m->status === Material::ACTIVE ? 'replace' : null,
                ! $org && $m->status === Material::ACTIVE && ($m->kind === Material::LINK || $current?->document?->isUsable()) ? 'share' : null,
                $m->status === Material::ACTIVE ? 'archive' : 'restore',
                $kept ? null : 'delete',
            ])),
        ];
        if (! $full) {
            return $row;
        }
        $mentorships = Mentorship::with('mentee')->whereIn('id', $shares->pluck('mentorship_id'))->get()->keyBy('id');
        $progress = Progress::whereIn('share_id', $shares->pluck('id'))->get()->keyBy('share_id');

        return $row + [
            'versions' => Version::with('document')->where('material_id', $m->id)->orderByDesc('version')->get()->map(fn (Version $v) => [
                'version' => $v->version, 'note' => $v->note, 'created_at' => $v->created_at?->toIso8601ZuluString(),
                'kind' => $v->url !== null ? 'link' : 'file', 'file' => $v->document ? $this->file($v->document) : null,
            ])->values(),
            'shares' => $org ? [] : $shares->map(fn (Share $s) => [
                'id' => $s->id, 'mentorship_id' => $s->mentorship_id,
                'mentee_name' => $mentorships->get($s->mentorship_id)?->mentee?->full_name,
                'shared_at' => $s->shared_at->toIso8601ZuluString(),
                'first_opened_at' => $progress->get($s->id)?->first_opened_at?->toIso8601ZuluString(),
                'done_at' => $progress->get($s->id)?->done_at?->toIso8601ZuluString(),
            ])->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function file(Document $d): array
    {
        return [
            'name' => $d->original_name, 'size_bytes' => (int) $d->size_bytes, 'mime_type' => $d->mime_type,
            'status' => $d->deleted_at !== null ? 'removed' : $d->scan_status,
        ];
    }

    /** @return array<string, mixed> */
    private function detailRules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'topic_id' => ['nullable', 'uuid', Rule::exists('mentor_topics', 'id')->where('status', MentorTopic::ACTIVE)],
            'usage' => ['required', Rule::in(Material::USAGES)],
            'licence' => ['required_if:usage,open_licence', 'nullable', 'string', 'max:100'],
        ];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function details(array $data): array
    {
        return [
            'title' => (string) $this->plain($data['title']),
            'description' => $this->plain($data['description'] ?? null) ?: null,
            'topic_id' => $data['topic_id'] ?? null,
            'usage' => $data['usage'],
            'licence' => $this->plain($data['licence'] ?? null),
        ];
    }

    private function mentorship(Request $request, string $mentorshipId, int $status = 200): JsonResponse
    {
        $mentorship = $this->work->mentorship($request->user(), $mentorshipId);

        return response()->json(['data' => $this->present->mentorship($request->user(), $mentorship)], $status);
    }

    /** The library owner: the organisation in the route (content managers, M7.6b), otherwise the mentor. */
    private function owner(Request $request): ContentOwner
    {
        $organisation = $request->route('organisation');

        return $organisation !== null ? $this->organisations->owner($request->user(), (string) $organisation) : ContentOwner::person($request->user());
    }

    private function materialId(Request $request): string
    {
        return (string) $request->route('material');
    }

    private function plain(?string $text): ?string
    {
        return $text === null ? null : SaveTalentProfileRequest::plainText($text);
    }
}
