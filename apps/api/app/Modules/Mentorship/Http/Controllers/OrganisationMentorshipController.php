<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Mentorship\Models\OrganisationMentorshipProfile as Profile;
use App\Modules\Mentorship\Services\Affiliations;
use App\Modules\Mentorship\Services\MentorshipRequests;
use App\Modules\Mentorship\Services\OrganisationMentorship;
use App\Modules\Mentorship\Services\ProfilePresenter;
use App\Modules\Mentorship\Services\RequestPresenter;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** An organisation's mentorship (M7.3 §4.3, D-151). Members only (404 otherwise); each action needs its key. */
class OrganisationMentorshipController extends Controller
{
    public function __construct(
        private readonly OrganisationMentorship $service,
        private readonly Affiliations $affiliations,
        private readonly ProfilePresenter $present,
        private readonly MentorshipRequests $requests,
        private readonly RequestPresenter $requestView,
    ) {}

    public function show(Request $request, string $organisation): JsonResponse
    {
        $member = $this->service->member($request->user(), $organisation);
        $org = $member->organisation;
        $profile = Profile::with(['topics', 'languages'])->where('organisation_id', $org->id)->first();

        return response()->json(['data' => [
            'organisation' => ['id' => $org->id, 'name' => $org->name, 'mode' => $org->mentorship_mode, 'verified' => $org->isVerified(), 'suspended' => $org->isSuspended()],
            'blocked_reason' => $this->service->blockedReason($org),
            'visible' => $this->service->visible($org, $profile),
            'your_keys' => $this->service->keysOf($member),
            'you_are_owner' => $member->isOwner(),
            'profile' => $profile === null ? null : [
                'status' => $profile->status, 'summary' => $profile->summary, 'how_we_mentor' => $profile->how_we_mentor,
                'published_at' => $profile->published_at?->toIso8601ZuluString(),
                'topics' => $profile->topics->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values(),
                'languages' => $profile->languages->map(fn ($l) => ['id' => $l->id, 'name' => $l->name])->values(),
            ],
            'missing' => $this->service->missing($profile),
        ]]);
    }

    public function mode(Request $request, string $organisation): JsonResponse
    {
        $data = $request->validate(['mode' => ['required', Rule::in(OrganisationMentorship::MODES)]]);
        $this->service->setMode($this->service->member($request->user(), $organisation), $data['mode']);

        return $this->show($request, $organisation);
    }

    public function permissions(Request $request, string $organisation): JsonResponse
    {
        $this->service->member($request->user(), $organisation);
        $members = OrganisationMember::with('user:id,first_name,last_name,email')->where('organisation_id', $organisation)->orderBy('joined_at')->orderBy('id')->get();

        return response()->json(['data' => $members->map(fn (OrganisationMember $m) => [
            'member_id' => $m->id, 'name' => $m->user->full_name, 'email' => $m->user->email, 'role' => $m->role, 'keys' => $this->service->keysOf($m),
        ])->values(), 'keys' => collect(Key::KEYS)->map(fn ($k) => ['key' => $k, 'label' => OrganisationMentorship::label($k)])->values()]);
    }

    public function setPermissions(Request $request, string $organisation, string $member): JsonResponse
    {
        $data = $request->validate(['keys' => ['present', 'array'], 'keys.*' => [Rule::in(Key::KEYS)]]);
        $keys = $this->service->setKeys($this->service->member($request->user(), $organisation), $member, $data['keys']);

        return response()->json(['data' => ['member_id' => $member, 'keys' => $keys]]);
    }

    public function saveProfile(Request $request, string $organisation): JsonResponse
    {
        foreach (['summary', 'how_we_mentor'] as $text) {
            if (is_string($request->input($text))) {
                $request->merge([$text => SaveTalentProfileRequest::plainText($request->input($text))]);
            }
        }
        $data = $request->validate([
            'summary' => ['sometimes', 'nullable', 'string', 'min:30', 'max:2000'],
            'how_we_mentor' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'topics' => ['sometimes', 'array'], 'topics.*' => ['uuid'],
            'languages' => ['sometimes', 'array'], 'languages.*' => ['uuid'],
        ]);
        $this->service->saveProfile($this->service->member($request->user(), $organisation), $data);

        return $this->show($request, $organisation);
    }

    public function publish(Request $request, string $organisation): JsonResponse
    {
        $this->service->publish($this->service->member($request->user(), $organisation));

        return $this->show($request, $organisation);
    }

    public function unpublish(Request $request, string $organisation): JsonResponse
    {
        $this->service->unpublish($this->service->member($request->user(), $organisation));

        return $this->show($request, $organisation);
    }

    public function preview(Request $request, string $organisation): JsonResponse
    {
        $member = $this->service->member($request->user(), $organisation);
        $profile = Profile::where('organisation_id', $member->organisation_id)->first();
        abort_if($profile === null, 404);

        return response()->json(['data' => $this->present->organisation($member->organisation, $profile)]);
    }

    public function affiliations(Request $request, string $organisation): JsonResponse
    {
        $member = $this->service->member($request->user(), $organisation);
        $this->service->require($member, Key::COORDINATOR);
        $rows = MentorAffiliation::with('user:id,first_name,last_name,email')->where('organisation_id', $organisation)
            ->orderByRaw("CASE status WHEN 'invited' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")->orderByDesc('invited_at')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn (MentorAffiliation $a) => [
            'id' => $a->id, 'mentor' => $a->user->full_name, 'email' => $a->user->email,
            'status' => $a->status === MentorAffiliation::INVITED && ! $a->isOpenInvitation() ? MentorAffiliation::EXPIRED : $a->status,
            'invited_at' => $a->invited_at->toIso8601ZuluString(), 'expires_at' => $a->expires_at->toIso8601ZuluString(),
            'responded_at' => $a->responded_at?->toIso8601ZuluString(), 'ended_at' => $a->ended_at?->toIso8601ZuluString(), 'end_reason' => $a->end_reason,
        ])->values(), 'limits' => ['per_organisation' => MentorAffiliation::MAX_PER_ORGANISATION, 'valid_days' => MentorAffiliation::VALID_DAYS]]);
    }

    public function invite(Request $request, string $organisation): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254']]);
        $this->affiliations->invite($this->service->member($request->user(), $organisation), $data['email']);

        return response()->json(['data' => ['message' => Affiliations::SENT]], 202);
    }

    public function revoke(Request $request, string $organisation, string $affiliation): JsonResponse
    {
        $this->affiliations->revoke($this->service->member($request->user(), $organisation), $affiliation);

        return response()->json(['data' => ['id' => $affiliation, 'status' => MentorAffiliation::REVOKED]]);
    }

    public function end(Request $request, string $organisation, string $affiliation): JsonResponse
    {
        $this->affiliations->endByOrganisation($this->service->member($request->user(), $organisation), $affiliation);

        return response()->json(['data' => ['id' => $affiliation, 'status' => MentorAffiliation::ENDED]]);
    }

    /* M7.4 (K2, D-156): requests to the organisation, handled by coordinators. */

    public function requests(Request $request, string $organisation): JsonResponse
    {
        $rows = $this->requests->forOrganisation($this->service->member($request->user(), $organisation));

        return response()->json(['data' => $rows->map(fn (MentorshipRequest $r) => $this->requestView->forOrganisation($r))->values(),
            'limits' => ['per_organisation' => MentorshipRequest::MAX_WAITING_PER_ORGANISATION, 'wait_days' => MentorshipRequest::WAIT_DAYS]]);
    }

    public function showRequest(Request $request, string $organisation, string $mentorshipRequest): JsonResponse
    {
        $member = $this->service->member($request->user(), $organisation);
        $found = $this->requests->organisationRequest($member, $mentorshipRequest);
        $waiting = $found->isWaiting();
        $profile = $waiting ? $this->requestView->sharedProfile($found, $request->user(), $member->organisation_id) : null;
        $mentors = $waiting && $found->status === MentorshipRequest::PENDING ? $this->requests->offerableMentors($found) : collect();

        return response()->json(['data' => $this->requestView->forOrganisation($found) + [
            'talent_profile' => $profile,
            'offerable_mentors' => $mentors->map(fn (MentorProfile $p) => ['mentor_profile_id' => $p->id, 'name' => $p->user->full_name, 'headline' => $p->headline])->values(),
        ]]);
    }

    public function offer(Request $request, string $organisation, string $mentorshipRequest): JsonResponse
    {
        $data = $request->validate(['mentor_profile_id' => ['required', 'uuid']]);
        $offered = $this->requests->offer($this->service->member($request->user(), $organisation), $mentorshipRequest, $data['mentor_profile_id']);

        return response()->json(['data' => $this->requestView->forOrganisation($offered->load(['mentee', 'offeredMentor', 'topics']))]);
    }

    public function declineRequest(Request $request, string $organisation, string $mentorshipRequest): JsonResponse
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:500']]);
        $declined = $this->requests->declineForOrganisation($this->service->member($request->user(), $organisation), $mentorshipRequest,
            isset($data['message']) ? SaveTalentProfileRequest::plainText($data['message']) : null);

        return response()->json(['data' => $this->requestView->forOrganisation($declined->load(['mentee', 'offeredMentor', 'topics']))]);
    }
}
