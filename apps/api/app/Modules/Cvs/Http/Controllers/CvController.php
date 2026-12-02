<?php

namespace App\Modules\Cvs\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cvs\Http\Requests\SaveCvRequest;
use App\Modules\Cvs\Http\Resources\CvResource;
use App\Modules\Cvs\Http\Resources\CvVersionResource;
use App\Modules\Cvs\Models\Cv;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Cvs\Models\PrimaryCv;
use App\Modules\Cvs\Services\CvService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The signed-in youth's own CVs (M2 Stage 7, D-041, D-094). Another user's CV is 404. */
class CvController extends Controller
{
    public function __construct(private readonly CvService $cvs) {}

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

    private function version(Request $request, CvVersion $version, int $status): JsonResponse
    {
        $resource = new CvVersionResource($version);
        $resource->withContent = true;
        $resource->primaryVersionId = PrimaryCv::whereKey($request->user()->id)->value('cv_version_id');

        return response()->json(['data' => $resource], $status);
    }
}
