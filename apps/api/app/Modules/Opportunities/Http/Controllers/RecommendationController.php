<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Opportunities\Services\Discovery;
use App\Modules\Opportunities\Services\OpportunityMatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * M3.10.3 (D-134 T5, T6): opportunities recommended from the young person's own Talent Profile, best
 * first, each with a short reason. Seen only by the person. `state` says why there are none: off,
 * no_profile, incomplete (nothing to match) or ready.
 */
class RecommendationController extends Controller
{
    public function index(Request $request, OpportunityMatcher $matcher, Discovery $discovery): JsonResponse
    {
        $result = $matcher->recommendedFor($request->user());

        return response()->json([
            'state' => $result['state'],
            'data' => array_map(fn (array $item) => $discovery->summary($item['posting']) + ['reason' => $item['reason']], $result['items']),
        ]);
    }
}
