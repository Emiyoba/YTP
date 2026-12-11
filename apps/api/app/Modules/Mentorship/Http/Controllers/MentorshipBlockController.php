<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Services\Blocks;
use App\Modules\Mentorship\Services\Discovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Blocking (M7.4, K5, D-156): the people the signed-in person has blocked; never who blocked them. */
class MentorshipBlockController extends Controller
{
    public function __construct(private readonly Blocks $blocks, private readonly Discovery $discovery) {}

    public function index(Request $request): JsonResponse
    {
        $blocks = $this->blocks->madeBy($request->user());
        $names = User::whereKey($blocks->pluck('blocked_id'))->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return response()->json(['data' => $blocks->map(fn (MentorshipBlock $b) => [
            'id' => $b->id, 'name' => $names->get($b->blocked_id)?->full_name, 'blocked_at' => $b->created_at->toIso8601ZuluString(),
        ])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['required', Rule::in(['mentor_profile', 'request', 'mentorship'])], 'id' => ['required', 'uuid']]);
        $this->discovery->requireDeclaration($request->user());
        $block = $this->blocks->block($request->user(), $data['from'], $data['id']);

        return response()->json(['data' => ['id' => $block->id]], 201);
    }

    public function destroy(Request $request, string $block): JsonResponse
    {
        $this->blocks->unblock($request->user(), $block);

        return response()->json(null, 204);
    }
}
