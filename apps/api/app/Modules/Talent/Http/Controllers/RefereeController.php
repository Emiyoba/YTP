<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Http\Requests\SaveRefereeRequest;
use App\Modules\Talent\Http\Resources\RefereeResource;
use App\Modules\Talent\Models\TalentReferee;
use App\Modules\Talent\Services\OwnedRecords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The signed-in youth's own referees (D-096). Optional; not a profile-completion item (D-068). */
class RefereeController extends Controller
{
    private const EVENT = 'referee';

    public function __construct(private readonly OwnedRecords $records) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => RefereeResource::collection($this->records->list($request->user(), TalentReferee::class)),
            'limit' => TalentReferee::MAX_PER_USER,
        ]);
    }

    public function store(SaveRefereeRequest $request): JsonResponse
    {
        $record = $this->records->create($request->user(), TalentReferee::class, $request->forSave(), TalentReferee::MAX_PER_USER, self::EVENT);

        return response()->json(['data' => new RefereeResource($record->fresh())], 201);
    }

    public function update(SaveRefereeRequest $request, string $referee): JsonResponse
    {
        $record = $this->records->findOwned($request->user(), TalentReferee::class, $referee);
        $this->records->update($request->user(), $record, $request->forSave(), self::EVENT);

        return response()->json(['data' => new RefereeResource($record->fresh())]);
    }

    public function destroy(Request $request, string $referee): Response
    {
        $record = $this->records->findOwned($request->user(), TalentReferee::class, $referee);
        $this->records->delete($request->user(), TalentReferee::class, $record, self::EVENT);

        return response()->noContent();
    }

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['present', 'array', 'max:'.TalentReferee::MAX_PER_USER], 'ids.*' => ['uuid']]);
        $this->records->reorder($request->user(), TalentReferee::class, $data['ids'], self::EVENT);

        return $this->index($request);
    }
}
