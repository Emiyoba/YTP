<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Services\Affiliations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The mentor's own affiliation invitations and affiliations (M7.3 §4.3). Routes need `mentorship.mentor`. */
class MentorAffiliationController extends Controller
{
    public function __construct(private readonly Affiliations $affiliations) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->affiliations->forMentor($request->user())->map(fn (MentorAffiliation $a) => [
            'id' => $a->id,
            'organisation' => ['id' => $a->organisation->id, 'name' => $a->organisation->name, 'type' => $a->organisation->type],
            'status' => $a->status === MentorAffiliation::INVITED && ! $a->isOpenInvitation() ? MentorAffiliation::EXPIRED : $a->status,
            'show_on_profile' => $a->show_on_profile,
            'invited_at' => $a->invited_at->toIso8601ZuluString(), 'expires_at' => $a->expires_at->toIso8601ZuluString(),
            'ended_at' => $a->ended_at?->toIso8601ZuluString(), 'end_reason' => $a->end_reason,
        ])->values(), 'limits' => ['per_mentor' => MentorAffiliation::MAX_PER_MENTOR]]);
    }

    public function accept(Request $request, string $affiliation): JsonResponse
    {
        $this->affiliations->accept($request->user(), $affiliation);

        return $this->index($request);
    }

    public function decline(Request $request, string $affiliation): JsonResponse
    {
        $this->affiliations->decline($request->user(), $affiliation);

        return $this->index($request);
    }

    public function leave(Request $request, string $affiliation): JsonResponse
    {
        $this->affiliations->leave($request->user(), $affiliation);

        return $this->index($request);
    }

    public function show(Request $request, string $affiliation): JsonResponse
    {
        $data = $request->validate(['show_on_profile' => ['required', 'boolean']]);
        $this->affiliations->show($request->user(), $affiliation, $data['show_on_profile']);

        return $this->index($request);
    }
}
