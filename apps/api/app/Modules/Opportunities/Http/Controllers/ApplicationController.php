<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Cvs\Services\CvPdfRenderer;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Support\FileInspector;
use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Models\ApplicationEvent;
use App\Modules\Opportunities\Models\ApplicationView;
use App\Modules\Opportunities\Models\Interview;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\PostingRevision;
use App\Modules\Opportunities\Services\Applications;
use App\Modules\Opportunities\Services\Discovery;
use App\Modules\Opportunities\Services\Interviews;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A young person's applications (M3.5, D-107): what they can send, a review of exactly what the
 * organisation will receive, sending, following, withdrawing and deleting a withdrawn one. Also the
 * signed file route shared with the organisation side.
 */
class ApplicationController extends Controller
{
    public function __construct(
        private readonly Applications $applications,
        private readonly Discovery $discovery,
        private readonly CvPdfRenderer $renderer,
    ) {}

    /** What the applicant can choose from for a posting. */
    public function options(Request $request): JsonResponse
    {
        $data = $request->validate(['posting' => ['required', 'uuid']]);
        $user = $request->user();
        $posting = $this->discovery->visible()->with(['organisation.logo', 'organisation.province', 'province'])->whereKey($data['posting'])->first();
        abort_if($posting === null, 404);
        $existing = Application::where('posting_id', $posting->id)->where('user_id', $user->id)->value('id');

        return response()->json(['data' => [
            'posting' => $this->discovery->summary($posting) + ['questions' => $posting->questions ?? []],
            'already_applied' => $existing,
            'cv_versions' => CvVersion::with(['cv', 'document'])->where('user_id', $user->id)->orderByDesc('created_at')->limit(50)->get()
                ->map(fn (CvVersion $v) => [
                    'id' => $v->id,
                    'title' => $v->cv?->title,
                    'version_number' => $v->version_number,
                    'source' => $v->document_id === null ? 'builder' : 'upload',
                    'ready' => $v->document_id === null || (bool) $v->document?->isUsable(),
                    'saved_at' => $v->created_at->toIso8601ZuluString(),
                ])->all(),
            'documents' => Document::where('user_id', $user->id)->where('purpose', 'evidence')->where('scan_status', Document::CLEAN)
                ->whereNull('deleted_at')->orderByDesc('created_at')->get()
                ->map(fn (Document $d) => ['id' => $d->id, 'name' => $d->original_name, 'size_bytes' => $d->size_bytes])->all(),
            'limits' => ['documents' => Application::MAX_DOCUMENTS, 'cover_note' => Application::MAX_COVER_NOTE, 'answer' => Application::MAX_ANSWER],
        ]]);
    }

    /** Exactly what the organisation will receive; nothing is saved. */
    public function preview(Request $request): JsonResponse
    {
        $input = $this->validated($request);
        $prepared = $this->applications->prepare($request->user(), $input['posting_id'], $input);

        return response()->json(['data' => [
            'organisation' => $prepared['posting']->organisation->name,
            'posting' => $prepared['posting']->title,
            'cv' => ['title' => $prepared['cv']->cv?->title, 'version_number' => $prepared['cv']->version_number, 'source' => $prepared['cv']->document_id === null ? 'builder' : 'upload'],
            'documents' => $prepared['documents']->map(fn (Document $d) => ['id' => $d->id, 'name' => $d->original_name])->all(),
            'cover_note' => $prepared['cover_note'],
            'answers' => $prepared['answers'],
            'profile' => $prepared['profile'],
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $this->validated($request);
        $application = $this->applications->submit($request->user(), $input['posting_id'], $input);

        return response()->json(['data' => $this->detail($application->fresh())], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $rows = Application::with('posting.organisation')->where('user_id', $request->user()->id)->orderByDesc('submitted_at')->get();

        return response()->json(['data' => $rows->map(fn (Application $a) => $this->summary($a))->all()]);
    }

    public function show(Request $request, string $application): JsonResponse
    {
        return response()->json(['data' => $this->detail($this->own($request, $application))]);
    }

    public function withdraw(Request $request, string $application): JsonResponse
    {
        $updated = $this->applications->withdraw($request->user(), $this->own($request, $application));

        return response()->json(['data' => $this->detail($updated)]);
    }

    public function destroy(Request $request, string $application): JsonResponse
    {
        $this->applications->deleteWithdrawn($request->user(), $this->own($request, $application));

        return response()->json(null, 204);
    }

    /** The applicant's own copy of a file they sent (not recorded as a view). */
    public function file(Request $request, string $application): JsonResponse
    {
        $model = $this->own($request, $application);
        $data = $request->validate(['resource' => ['required', 'in:cv,document'], 'document_id' => ['required_if:resource,document', 'nullable', 'uuid']]);

        return response()->json(['data' => $this->applications->fileLink($request->user(), $model, $data['resource'], $data['document_id'] ?? null, false)]);
    }

    /**
     * Streams an application's CV or document. Reached only through a signed 5-minute link, with the
     * same person's session; re-checks access and the file at stream time.
     */
    public function content(Request $request, string $application): Response|StreamedResponse
    {
        $viewer = $request->user();
        $model = Application::with('posting')->find($application);
        abort_unless($model !== null && $model->anonymised_at === null && $request->query('viewer') === $viewer->id && $this->applications->canOpen($viewer, $model), 404);
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cache-Control' => 'no-store, private',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Referrer-Policy' => 'no-referrer',
        ];

        if ($request->query('resource') === 'cv' && $model->cv_source === 'builder') {
            $pdf = $this->renderer->pdf($model->cv_content ?? []);
            $name = FileInspector::cleanName(($model->cv_title ?: 'CV').'.pdf', 'pdf');

            return response($pdf, 200, $headers + [
                'Content-Type' => 'application/pdf',
                'Content-Length' => (string) strlen($pdf),
                'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, 'cv.pdf'),
            ]);
        }
        $document = match ($request->query('resource')) {
            'cv' => $model->cvDocument,
            'document' => $model->documents()->whereKey((string) $request->query('document'))->first(),
            default => null,
        };
        abort_unless($document !== null && $document->isUsable(), 404);
        $stream = Storage::disk(config('documents.disk'))->readStream((string) $document->storage_key);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, $headers + [
            'Content-Type' => $document->mime_type,
            'Content-Length' => (string) $document->size_bytes,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, (string) $document->original_name, 'file.'.$document->extension),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $clean = [];
        if (is_string($request->input('cover_note'))) {
            $clean['cover_note'] = SaveTalentProfileRequest::plainText($request->input('cover_note'));
        }
        if (is_array($request->input('answers'))) {
            $clean['answers'] = array_map(fn ($a) => is_string($a) ? SaveTalentProfileRequest::plainText($a) : $a, $request->input('answers'));
        }
        $request->merge($clean);

        return $request->validate([
            'posting_id' => ['required', 'uuid'],
            'cv_version_id' => ['required', 'uuid'],
            'document_ids' => ['sometimes', 'array', 'max:'.Application::MAX_DOCUMENTS],
            'document_ids.*' => ['uuid'],
            'cover_note' => ['nullable', 'string', 'max:'.Application::MAX_COVER_NOTE],
            'answers' => ['sometimes', 'array', 'max:'.Posting::MAX_QUESTIONS],
            'answers.*' => ['nullable', 'string', 'max:'.Application::MAX_ANSWER],
        ], ['cv_version_id.required' => 'Choose the CV to send.']);
    }

    private function own(Request $request, string $id): Application
    {
        $application = Application::with('posting.organisation')->where('user_id', $request->user()->id)->whereKey($id)->first();
        abort_if($application === null, 404);

        return $application;
    }

    /** @return array<string, mixed> */
    private function summary(Application $a): array
    {
        return [
            'id' => $a->id,
            'status' => $a->status,
            'submitted_at' => $a->submitted_at->toIso8601ZuluString(),
            'posting' => [
                'id' => $a->posting->id,
                'title' => $a->posting->title,
                'type' => $a->posting->type,
                'status' => $a->posting->effectiveStatus(),
                'organisation' => $a->posting->organisation->name,
            ],
        ];
    }

    /** The applicant's view: what they sent, the status history, and who opened their files (organisation only). @return array<string, mixed> */
    private function detail(Application $a): array
    {
        $a->loadMissing(['posting.organisation', 'documents', 'events', 'views']);

        return $this->summary($a) + [
            'cv' => ['title' => $a->cv_title, 'source' => $a->cv_source],
            'documents' => $a->documents->map(fn (Document $d) => ['id' => $d->id, 'name' => $d->original_name])->values()->all(),
            'cover_note' => $a->cover_note,
            'answers' => $a->answers ?? [],
            // M3.9.3: interviews, newest first.
            'interviews' => Interview::where('application_id', $a->id)->orderByDesc('created_at')->orderByDesc('id')->get()->map(fn (Interview $i) => Interviews::present($i))->values()->all(),
            'history' => $a->events->map(fn (ApplicationEvent $e) => ['status' => $e->to_status, 'by' => $e->actor_kind, 'at' => $e->created_at->toIso8601ZuluString()])->values()->all(),
            // "Viewed by Acme Ltd, 3 December": the organisation's name, never the person.
            'views' => $a->views->map(fn (ApplicationView $v) => [
                'organisation' => $a->posting->organisation->name, 'resource' => $v->resource, 'at' => $v->created_at->toIso8601ZuluString(),
            ])->values()->all(),
            // Applicants are told when the posting's terms changed after they applied (M3_PLAN §M3.3).
            'terms_changed_at' => PostingRevision::where('posting_id', $a->posting_id)->where('created_at', '>', $a->submitted_at)->orderBy('created_at')
                ->pluck('created_at')->map(fn ($t) => $t->toIso8601ZuluString())->all(),
            'can_withdraw' => ! in_array($a->status, Application::FINAL, true),
            'can_delete' => $a->status === Application::WITHDRAWN,
        ];
    }
}
