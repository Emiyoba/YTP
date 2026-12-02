<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Http\Requests\SaveExperienceRequest;
use App\Modules\Talent\Http\Resources\ExperienceResource;
use App\Modules\Talent\Models\TalentExperience;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\OwnedRecords;
use App\Modules\Talent\Services\ProfileCompleteness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The signed-in youth's own experience records (D-084). */
class ExperienceController extends Controller
{
    private const EVENT = 'experience';

    public function __construct(
        private readonly OwnedRecords $records,
        private readonly ProfileCompleteness $completeness,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => ExperienceResource::collection($this->records->list($request->user(), TalentExperience::class)->load('evidence.document')),
            'limit' => TalentExperience::MAX_PER_USER,
        ]);
    }

    public function store(SaveExperienceRequest $request): JsonResponse
    {
        $record = $this->records->create($request->user(), TalentExperience::class, $request->forSave(), TalentExperience::MAX_PER_USER, self::EVENT);

        return $this->saved($request, $record, 201);
    }

    public function update(SaveExperienceRequest $request, string $experience): JsonResponse
    {
        $record = $this->records->findOwned($request->user(), TalentExperience::class, $experience);
        $this->records->update($request->user(), $record, $request->forSave(), self::EVENT);

        return $this->saved($request, $record, 200);
    }

    public function destroy(Request $request, string $experience): Response
    {
        $record = $this->records->findOwned($request->user(), TalentExperience::class, $experience);
        $this->records->delete($request->user(), TalentExperience::class, $record, self::EVENT);

        return response()->noContent();
    }

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['present', 'array', 'max:'.TalentExperience::MAX_PER_USER], 'ids.*' => ['uuid']]);
        $this->records->reorder($request->user(), TalentExperience::class, $data['ids'], self::EVENT);

        return $this->index($request);
    }

    private function saved(Request $request, TalentExperience $record, int $status): JsonResponse
    {
        $profile = TalentProfile::where('user_id', $request->user()->id)->first();

        return response()->json([
            'data' => new ExperienceResource($record->fresh()),
            'completeness' => $this->completeness->for($profile, $request->user()),
        ], $status);
    }
}
