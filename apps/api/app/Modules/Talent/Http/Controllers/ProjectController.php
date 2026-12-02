<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Http\Requests\SaveProjectRequest;
use App\Modules\Talent\Http\Resources\ProjectResource;
use App\Modules\Talent\Models\TalentProject;
use App\Modules\Talent\Services\OwnedRecords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The signed-in youth's own projects (D-084). Not a profile-completion item (D-070). */
class ProjectController extends Controller
{
    private const EVENT = 'project';

    public function __construct(private readonly OwnedRecords $records) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => ProjectResource::collection($this->records->list($request->user(), TalentProject::class)->load('evidence.document')),
            'limit' => TalentProject::MAX_PER_USER,
        ]);
    }

    public function store(SaveProjectRequest $request): JsonResponse
    {
        $record = $this->records->create($request->user(), TalentProject::class, $request->forSave(), TalentProject::MAX_PER_USER, self::EVENT);

        return response()->json(['data' => new ProjectResource($record->fresh())], 201);
    }

    public function update(SaveProjectRequest $request, string $project): JsonResponse
    {
        $record = $this->records->findOwned($request->user(), TalentProject::class, $project);
        $this->records->update($request->user(), $record, $request->forSave(), self::EVENT);

        return response()->json(['data' => new ProjectResource($record->fresh())]);
    }

    public function destroy(Request $request, string $project): Response
    {
        $record = $this->records->findOwned($request->user(), TalentProject::class, $project);
        $this->records->delete($request->user(), TalentProject::class, $record, self::EVENT);

        return response()->noContent();
    }

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['present', 'array', 'max:'.TalentProject::MAX_PER_USER], 'ids.*' => ['uuid']]);
        $this->records->reorder($request->user(), TalentProject::class, $data['ids'], self::EVENT);

        return $this->index($request);
    }
}
