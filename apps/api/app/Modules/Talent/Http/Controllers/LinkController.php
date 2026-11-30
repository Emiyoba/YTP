<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Http\Requests\SaveLinkRequest;
use App\Modules\Talent\Http\Resources\LinkResource;
use App\Modules\Talent\Models\TalentLink;
use App\Modules\Talent\Services\OwnedRecords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The signed-in youth's own profile links (D-084). Not a profile-completion item (D-070). */
class LinkController extends Controller
{
    private const EVENT = 'link';

    public function __construct(private readonly OwnedRecords $records) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => LinkResource::collection($this->records->list($request->user(), TalentLink::class)),
            'limit' => TalentLink::MAX_PER_USER,
        ]);
    }

    public function store(SaveLinkRequest $request): JsonResponse
    {
        $record = $this->records->create($request->user(), TalentLink::class, $request->forSave(), TalentLink::MAX_PER_USER, self::EVENT);

        return response()->json(['data' => new LinkResource($record->fresh())], 201);
    }

    public function update(SaveLinkRequest $request, string $link): JsonResponse
    {
        $record = $this->records->findOwned($request->user(), TalentLink::class, $link);
        $this->records->update($request->user(), $record, $request->forSave(), self::EVENT);

        return response()->json(['data' => new LinkResource($record->fresh())]);
    }

    public function destroy(Request $request, string $link): Response
    {
        $record = $this->records->findOwned($request->user(), TalentLink::class, $link);
        $this->records->delete($request->user(), TalentLink::class, $record, self::EVENT);

        return response()->noContent();
    }

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['present', 'array', 'max:'.TalentLink::MAX_PER_USER], 'ids.*' => ['uuid']]);
        $this->records->reorder($request->user(), TalentLink::class, $data['ids'], self::EVENT);

        return $this->index($request);
    }
}
