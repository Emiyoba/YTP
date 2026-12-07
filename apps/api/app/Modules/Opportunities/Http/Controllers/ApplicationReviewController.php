<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Models\Document;
use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Models\ApplicationEvent;
use App\Modules\Opportunities\Models\ApplicationNote;
use App\Modules\Opportunities\Models\Interview;
use App\Modules\Opportunities\Services\Applications;
use App\Modules\Opportunities\Services\Interviews;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A posting's applications in the Employer workspace (M3.5, D-107). Owners see and handle every
 * posting's applications; recruiters those of the postings they created. The content of an
 * application never changes; the organisation moves its status and keeps internal notes. Profile
 * information is self-declared (D-068).
 */
class ApplicationReviewController extends Controller
{
    public function __construct(private readonly Applications $applications) {}

    public function index(Request $request, string $organisation, string $posting): JsonResponse
    {
        [, $model] = $this->applications->forOrganisation($request->user(), $organisation, $posting);
        $filters = $request->validate(['status' => ['nullable', Rule::in(Application::STATUSES)]]);
        $rows = Application::where('posting_id', $model->id)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderBy('submitted_at')->limit(500)->get();

        return response()->json([
            'data' => $rows->map(fn (Application $a) => [
                'id' => $a->id,
                'name' => $a->anonymised_at ? null : ($a->profile_snapshot['name'] ?? null),
                'status' => $a->status,
                'submitted_at' => $a->submitted_at->toIso8601ZuluString(),
                'anonymised' => $a->anonymised_at !== null,
            ])->all(),
            'posting' => ['id' => $model->id, 'title' => $model->title, 'status' => $model->effectiveStatus()],
            'counts' => Application::where('posting_id', $model->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function show(Request $request, string $organisation, string $posting, string $application): JsonResponse
    {
        [, , $model] = $this->applications->forOrganisation($request->user(), $organisation, $posting, $application);

        return response()->json(['data' => $this->detail($model)]);
    }

    public function move(Request $request, string $organisation, string $posting, string $application): JsonResponse
    {
        [, , $model] = $this->applications->forOrganisation($request->user(), $organisation, $posting, $application);
        $data = $request->validate(['status' => ['required', Rule::in([Application::UNDER_REVIEW, Application::SHORTLISTED, Application::SELECTED, Application::UNSUCCESSFUL])]]);
        $updated = $this->applications->move($request->user(), $model, $data['status']);

        return response()->json(['data' => $this->detail($updated)]);
    }

    public function note(Request $request, string $organisation, string $posting, string $application): JsonResponse
    {
        [, , $model] = $this->applications->forOrganisation($request->user(), $organisation, $posting, $application);
        if (is_string($request->input('body'))) {
            $request->merge(['body' => SaveTalentProfileRequest::plainText($request->input('body'))]);
        }
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $this->applications->addNote($request->user(), $model, $data['body']);

        return response()->json(['data' => $this->detail($model->fresh())], 201);
    }

    /** A signed link to the CV or a document; each opening is recorded and shown to the applicant. */
    public function file(Request $request, string $organisation, string $posting, string $application): JsonResponse
    {
        [, , $model] = $this->applications->forOrganisation($request->user(), $organisation, $posting, $application);
        $data = $request->validate(['resource' => ['required', 'in:cv,document'], 'document_id' => ['required_if:resource,document', 'nullable', 'uuid']]);

        return response()->json(['data' => $this->applications->fileLink($request->user(), $model, $data['resource'], $data['document_id'] ?? null, true)]);
    }

    /** @return array<string, mixed> */
    private function detail(Application $a): array
    {
        $a->loadMissing(['documents', 'events.actor', 'notes.author']);
        $anonymised = $a->anonymised_at !== null;

        return [
            'id' => $a->id,
            'status' => $a->status,
            'submitted_at' => $a->submitted_at->toIso8601ZuluString(),
            'decided_at' => $a->decided_at?->toIso8601ZuluString(),
            'anonymised' => $anonymised,
            'profile' => $anonymised ? null : $a->profile_snapshot,
            'cv' => $anonymised ? null : ['title' => $a->cv_title, 'source' => $a->cv_source],
            'documents' => $anonymised ? [] : $a->documents->map(fn (Document $d) => ['id' => $d->id, 'name' => $d->original_name])->values()->all(),
            'cover_note' => $a->cover_note,
            'answers' => $a->answers ?? [],
            // M3.9.3: interviews, newest first (seen only by the applicant and members who may see the application).
            'interviews' => Interview::where('application_id', $a->id)->orderByDesc('created_at')->orderByDesc('id')->get()->map(fn (Interview $i) => Interviews::present($i))->values()->all(),
            'history' => $a->events->map(fn (ApplicationEvent $e) => [
                'status' => $e->to_status, 'by' => $e->actor_kind,
                'actor' => $e->actor_kind === 'organisation' ? $e->actor?->full_name : null,
                'at' => $e->created_at->toIso8601ZuluString(),
            ])->values()->all(),
            'notes' => $a->notes->map(fn (ApplicationNote $n) => ['id' => $n->id, 'author' => $n->author?->full_name, 'body' => $n->body, 'at' => $n->created_at->toIso8601ZuluString()])->values()->all(),
            'moves' => $anonymised ? [] : (Application::ORGANISATION_MOVES[$a->status] ?? []),
        ];
    }
}
