<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Http\Requests\SaveEducationRequest;
use App\Modules\Talent\Http\Resources\EducationResource;
use App\Modules\Talent\Models\TalentEducation;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\OwnedRecords;
use App\Modules\Talent\Services\ProfileCompleteness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The signed-in youth's own education records (D-048). */
class EducationController extends Controller
{
    private const EVENT = 'education';

    public function __construct(
        private readonly OwnedRecords $records,
        private readonly ProfileCompleteness $completeness,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => EducationResource::collection($this->records->list($request->user(), TalentEducation::class)->load('evidence.document')),
            'limit' => TalentEducation::MAX_PER_USER,
        ]);
    }

    public function store(SaveEducationRequest $request): JsonResponse
    {
        $record = $this->records->create($request->user(), TalentEducation::class, $request->forSave(), TalentEducation::MAX_PER_USER, self::EVENT);

        return $this->saved($request, $record, 201);
    }

    public function update(SaveEducationRequest $request, string $education): JsonResponse
    {
        $record = $this->records->findOwned($request->user(), TalentEducation::class, $education);
        $this->records->update($request->user(), $record, $request->forSave(), self::EVENT);

        return $this->saved($request, $record, 200);
    }

    public function destroy(Request $request, string $education): Response
    {
        $record = $this->records->findOwned($request->user(), TalentEducation::class, $education);
        $this->records->delete($request->user(), TalentEducation::class, $record, self::EVENT);

        return response()->noContent();
    }

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['present', 'array', 'max:'.TalentEducation::MAX_PER_USER], 'ids.*' => ['uuid']]);
        $this->records->reorder($request->user(), TalentEducation::class, $data['ids'], self::EVENT);

        return $this->index($request);
    }

    private function saved(Request $request, TalentEducation $record, int $status): JsonResponse
    {
        $profile = TalentProfile::where('user_id', $request->user()->id)->first();

        return response()->json([
            'data' => new EducationResource($record->fresh()),
            'completeness' => $this->completeness->for($profile, $request->user()),
        ], $status);
    }
}
