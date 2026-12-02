<?php

namespace App\Modules\Cvs\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cvs\Http\Requests\SaveCvRequest;
use App\Modules\Cvs\Http\Resources\CvResource;
use App\Modules\Cvs\Http\Resources\CvVersionResource;
use App\Modules\Cvs\Models\Cv;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Cvs\Models\PrimaryCv;
use App\Modules\Cvs\Services\CvPdfRenderer;
use App\Modules\Cvs\Services\CvService;
use App\Modules\Documents\Support\FileInspector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The signed-in youth's own CVs (M2 Stage 7, D-041, D-094). Another user's CV is 404. */
class CvController extends Controller
{
    public function __construct(
        private readonly CvService $cvs,
        private readonly CvPdfRenderer $renderer,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $list = Cv::with('versions')->where('user_id', $request->user()->id)->orderByDesc('updated_at')->get();

        return response()->json([
            'data' => CvResource::collection($list),
            'meta' => [
                'limit' => Cv::MAX_PER_USER,
                'primary_version_id' => PrimaryCv::whereKey($request->user()->id)->value('cv_version_id'),
            ],
        ]);
    }

    public function store(SaveCvRequest $request): JsonResponse
    {
        $cv = $this->cvs->createBuilt($request->user(), trim((string) $request->input('title')), (string) $request->input('template'));

        return (new CvResource($cv->load('versions')))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $cv): CvResource
    {
        return new CvResource($this->cvs->findOwned($request->user(), $cv)->load('versions'));
    }

    public function update(SaveCvRequest $request, string $cv): CvResource
    {
        $model = $this->cvs->findOwned($request->user(), $cv);
        $changes = $request->safe()->only(['title', 'template', 'draft']);
        if (isset($changes['title'])) {
            $changes['title'] = trim($changes['title']);
        }

        return new CvResource($this->cvs->update($request->user(), $model, $changes)->load('versions'));
    }

    public function destroy(Request $request, string $cv): Response
    {
        $this->cvs->delete($request->user(), $this->cvs->findOwned($request->user(), $cv));

        return response()->noContent();
    }

    public function preview(Request $request, string $cv): JsonResponse
    {
        return response()->json(['data' => $this->cvs->preview($request->user(), $this->cvs->findOwned($request->user(), $cv))]);
    }

    public function refresh(Request $request, string $cv): CvResource
    {
        return new CvResource($this->cvs->refresh($request->user(), $this->cvs->findOwned($request->user(), $cv))->load('versions'));
    }

    public function duplicate(Request $request, string $cv): JsonResponse
    {
        $copy = $this->cvs->duplicate($request->user(), $this->cvs->findOwned($request->user(), $cv));

        return (new CvResource($copy->load('versions')))->response()->setStatusCode(201);
    }

    public function versions(Request $request, string $cv): JsonResponse
    {
        $model = $this->cvs->findOwned($request->user(), $cv)->load('versions');

        return response()->json(['data' => (new CvResource($model))->toArray($request)['versions']]);
    }

    public function saveVersion(Request $request, string $cv): JsonResponse
    {
        $version = $this->cvs->saveVersion($request->user(), $this->cvs->findOwned($request->user(), $cv));

        return $this->version($request, $version, 201);
    }

    public function showVersion(Request $request, string $cv, int $version): JsonResponse
    {
        $model = $this->cvs->findOwned($request->user(), $cv);

        return $this->version($request, $this->cvs->findVersion($request->user(), $model, $version), 200);
    }

    public function setPrimary(Request $request, string $cv, int $version): JsonResponse
    {
        $model = $this->cvs->findOwned($request->user(), $cv);
        $saved = $this->cvs->findVersion($request->user(), $model, $version);
        $this->cvs->setPrimary($request->user(), $saved);

        return response()->json(['data' => ['primary_version_id' => $saved->id]]);
    }

    public function destroyVersion(Request $request, string $cv, int $version): JsonResponse
    {
        $model = $this->cvs->findOwned($request->user(), $cv);
        $wasPrimary = $this->cvs->deleteVersion($request->user(), $model, $this->cvs->findVersion($request->user(), $model, $version));

        return response()->json(['data' => [
            'primary_cleared' => $wasPrimary,
            'message' => $wasPrimary ? 'This was your primary CV. You have no primary CV until you choose one.' : null,
        ]]);
    }

    public function download(Request $request, string $cv, int $version): JsonResponse
    {
        $model = $this->cvs->findOwned($request->user(), $cv);

        return response()->json(['data' => $this->cvs->issueDownload($request->user(), $this->cvs->findVersion($request->user(), $model, $version))]);
    }

    /**
     * The download itself: reached only through a signed link (5 minutes) and with the owner's
     * session; everything is checked again here. Built versions are rendered from their snapshot.
     */
    public function content(Request $request, string $cv, int $version): Response|StreamedResponse
    {
        $model = Cv::where('user_id', $request->user()->id)->whereKey($cv)->first();
        abort_if($model === null, 404);
        $saved = CvVersion::where('user_id', $request->user()->id)->where('cv_id', $model->id)->where('version_number', $version)->first();
        abort_if($saved === null, 404);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cache-Control' => 'no-store, private',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Referrer-Policy' => 'no-referrer',
        ];

        if ($saved->document_id === null) {
            $pdf = $this->renderer->pdf($saved->content);
            $name = FileInspector::cleanName("{$model->title} (version {$saved->version_number}).pdf", 'pdf');

            return response($pdf, 200, $headers + [
                'Content-Type' => 'application/pdf',
                'Content-Length' => (string) strlen($pdf),
                'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, "cv-version-{$saved->version_number}.pdf"),
            ]);
        }

        $document = $saved->document;
        abort_unless($document !== null && $document->isUsable(), 404);
        $stream = Storage::disk(config('documents.disk'))->readStream((string) $document->storage_key);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, $headers + [
            'Content-Type' => $document->mime_type,
            'Content-Length' => (string) $document->size_bytes,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, (string) $document->original_name, 'cv.'.$document->extension),
        ]);
    }

    private function version(Request $request, CvVersion $version, int $status): JsonResponse
    {
        $resource = new CvVersionResource($version);
        $resource->withContent = true;
        $resource->primaryVersionId = PrimaryCv::whereKey($request->user()->id)->value('cv_version_id');

        return response()->json(['data' => $resource], $status);
    }
}
