<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documents\Http\Resources\EvidenceResource;
use App\Modules\Documents\Services\EvidenceLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Attach and detach supporting documents on the signed-in youth's own profile
 * records (M2 Stage 6.3, D-088). Another user's record or document is 404.
 */
class EvidenceController extends Controller
{
    public function __construct(private readonly EvidenceLinks $links) {}

    public function attach(Request $request, string $collection, string $record, string $document): JsonResponse
    {
        $links = $this->links->attach($request->user(), $collection, $record, $document);

        return response()->json(['data' => EvidenceResource::collection($links)]);
    }

    public function detach(Request $request, string $collection, string $record, string $document): Response
    {
        $this->links->detach($request->user(), $collection, $record, $document);

        return response()->noContent();
    }
}
