<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Services\MentorshipRequests;
use App\Modules\Mentorship\Services\RequestPresenter;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The mentor's side of requests (M7.4 §4.3, §4.4, D-156). Routes need `mentorship.mentor`. */
class MentorRequestController extends Controller
{
    public function __construct(private readonly MentorshipRequests $requests, private readonly RequestPresenter $present) {}

    public function received(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => $this->requests->receivedBy($user)->map(fn (MentorshipRequest $r) => $this->present->forMentor($user, $r))->values()]);
    }

    public function show(Request $request, string $mentorshipRequest): JsonResponse
    {
        $user = $request->user();
        $found = $this->requests->forMentor($user, $mentorshipRequest);
        $profile = $this->requests->mentorMaySeeProfile($user, $found) ? $this->present->sharedProfile($found, $user, null) : null;

        return response()->json(['data' => $this->present->forMentor($user, $found) + ['talent_profile' => $profile]]);
    }

    public function accept(Request $request, string $mentorshipRequest): JsonResponse
    {
        $mentorship = $this->requests->accept($request->user(), $mentorshipRequest);

        return response()->json(['data' => $this->present->mentorship($request->user(), $mentorship->load(['mentor', 'mentee', 'organisation', 'request.topics']))], 201);
    }

    public function decline(Request $request, string $mentorshipRequest): JsonResponse
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:500']]);
        $declined = $this->requests->decline($request->user(), $mentorshipRequest, isset($data['message']) ? SaveTalentProfileRequest::plainText($data['message']) : null);

        return response()->json(['data' => $this->present->forMentor($request->user(), $declined->load(['mentee', 'organisation', 'topics']))]);
    }
}
