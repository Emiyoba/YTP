<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipProfileView;
use App\Modules\Mentorship\Models\MentorshipProgrammeApplication;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Services\Discovery;
use App\Modules\Mentorship\Services\MentorshipRequests;
use App\Modules\Mentorship\Services\Mentorships;
use App\Modules\Mentorship\Services\RequestPresenter;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The mentee's side (M7.4 §4.3, §4.4, D-156): requests, mentorships and who opened their shared profile. */
class MenteeRequestController extends Controller
{
    public function __construct(
        private readonly MentorshipRequests $requests,
        private readonly Mentorships $mentorships,
        private readonly RequestPresenter $present,
        private readonly Discovery $discovery,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => $this->requests->sentBy($user)->map(fn (MentorshipRequest $r) => $this->present->forMentee($r))->values(),
            'limits' => $this->requests->limitsFor($user),
            'has_talent_profile' => TalentProfile::where('user_id', $user->id)->exists(),
            'adult_declared' => $user->mentorship_adult_declared_at !== null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        foreach (['objectives', 'message', 'background'] as $text) {
            if (is_string($request->input($text))) {
                $request->merge([$text => SaveTalentProfileRequest::plainText($request->input($text))]);
            }
        }
        $data = $request->validate([
            'mentor_profile_id' => ['required_without:organisation_id', 'prohibits:organisation_id', 'nullable', 'uuid'],
            'organisation_id' => ['required_without:mentor_profile_id', 'nullable', 'uuid'],
            'objectives' => ['required', 'string', 'min:20', 'max:1000'],
            'message' => ['nullable', 'string', 'max:1000'],
            'background' => ['nullable', 'string', 'max:500'],
            'frequency' => ['required', Rule::in(MentorshipRequest::FREQUENCIES)],
            'duration_months' => ['required', 'integer', Rule::in(MentorshipRequest::DURATIONS)],
            'share_talent_profile' => ['sometimes', 'boolean'],
            'topics' => ['required', 'array', 'min:1', 'max:'.MentorshipRequest::MAX_TOPICS],
            'topics.*' => ['uuid'],
        ]);
        $this->discovery->requireDeclaration($request->user());
        $sent = $this->requests->send($request->user(), array_filter($data, fn ($v) => $v !== null));

        return response()->json(['data' => $this->present->forMentee($sent->load(['mentor', 'organisation', 'topics']))], 201);
    }

    public function withdraw(Request $request, string $mentorshipRequest): JsonResponse
    {
        $withdrawn = $this->requests->withdraw($request->user(), $mentorshipRequest);

        return response()->json(['data' => $this->present->forMentee($withdrawn->load(['mentor', 'organisation', 'topics']))]);
    }

    public function mentorships(Request $request): JsonResponse
    {
        $as = $request->validate(['as' => ['nullable', Rule::in(['mentee', 'mentor'])]])['as'] ?? 'mentee';
        abort_if($as === 'mentor' && ! $request->user()->hasPermission('mentorship.mentor'), 403);
        $rows = $this->mentorships->forPerson($request->user(), $as);
        $payload = ['data' => $rows->map(fn (Mentorship $m) => $this->present->mentorship($request->user(), $m))->values()];
        if ($as === 'mentor') {
            $payload['capacity'] = [
                'used' => $this->mentorships->openCount($request->user()->id),
                'max' => (int) MentorProfile::where('user_id', $request->user()->id)->value('max_active_mentees'),
            ];
        }

        return response()->json($payload);
    }

    public function end(Request $request, string $mentorship): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $ended = $this->mentorships->end($request->user(), $mentorship, isset($data['note']) ? SaveTalentProfileRequest::plainText($data['note']) : null);

        return response()->json(['data' => $this->present->mentorship($request->user(), $ended->load(['mentor', 'mentee', 'organisation', 'request.topics']))]);
    }

    public function profileViews(Request $request): JsonResponse
    {
        $views = MentorshipProfileView::with(['viewer:id,first_name,last_name', 'organisation:id,name'])
            ->where(fn ($q) => $q->whereIn('mentorship_request_id', MentorshipRequest::where('mentee_id', $request->user()->id)->select('id'))
                ->orWhereIn('programme_application_id', MentorshipProgrammeApplication::where('applicant_id', $request->user()->id)->select('id')))
            ->orderByDesc('viewed_at')->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $views->map(fn (MentorshipProfileView $v) => $this->present->view($v))->values()]);
    }
}
