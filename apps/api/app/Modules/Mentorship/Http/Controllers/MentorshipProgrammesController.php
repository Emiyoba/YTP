<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Models\MentorshipProfileView;
use App\Modules\Mentorship\Models\MentorshipProgramme as Programme;
use App\Modules\Mentorship\Models\MentorshipProgrammeApplication as Application;
use App\Modules\Mentorship\Models\MentorshipProgrammeMember as Member;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor as ProgrammeMentor;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Mentorship\Services\Discovery;
use App\Modules\Mentorship\Services\OrganisationMentorship;
use App\Modules\Mentorship\Services\ProgrammeParticipants;
use App\Modules\Mentorship\Services\ProgrammePresenter;
use App\Modules\Mentorship\Services\Programmes;
use App\Modules\Mentorship\Services\RequestPresenter;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Mentorship programmes (M7.7a, M7_7_PLAN §4.5, D-179). Three sides: the organisation (managers, admins and
 * coordinators, each checked on the server), the mentor (invitations and offered participants) and the
 * applicant (discovery, applying, confirming and leaving). Everything else is 404.
 */
class MentorshipProgrammesController extends Controller
{
    public function __construct(
        private readonly Programmes $programmes,
        private readonly ProgrammeParticipants $participants,
        private readonly ProgrammePresenter $present,
        private readonly OrganisationMentorship $organisations,
        private readonly Discovery $discovery,
        private readonly RequestPresenter $requests,
    ) {}

    /* The organisation ------------------------------------------------------------------------- */

    public function index(Request $request, string $organisation): JsonResponse
    {
        $member = $this->programmes->member($request->user(), $organisation);
        $rows = $this->programmes->forMember($member);

        return response()->json([
            'data' => $rows->map(fn (Programme $p) => $this->present->row($p, $member))->values(),
            'meta' => [
                'can_create' => $this->organisations->has($member, Key::PROGRAMME_MANAGER) && $member->organisation->mentorship_mode === 'offers',
                'max_programmes' => Programme::MAX_PER_ORGANISATION, 'max_places' => Programme::MAX_PLACES, 'max_eligibility' => Programme::MAX_ELIGIBILITY,
                'max_topics' => Programme::MAX_TOPICS, 'max_months' => Programme::MAX_MONTHS, 'today' => Programmes::today(),
                'managers_available' => $this->managerCandidates($member->organisation_id),
            ],
        ]);
    }

    public function show(Request $request, string $organisation, string $programme): JsonResponse
    {
        $member = $this->programmes->member($request->user(), $organisation);

        return response()->json(['data' => $this->present->full($this->programmes->find($member, $programme)->load('topics'), $member)]);
    }

    public function store(Request $request, string $organisation): JsonResponse
    {
        $member = $this->programmes->member($request->user(), $organisation);
        $created = $this->programmes->create($member, $this->details($request));

        return response()->json(['data' => $this->present->full($created->load('topics'), $member)], 201);
    }

    public function update(Request $request, string $organisation, string $programme): JsonResponse
    {
        $member = $this->programmes->member($request->user(), $organisation);
        $updated = $this->programmes->update($member, $programme, $this->details($request));

        return response()->json(['data' => $this->present->full($updated->fresh('topics'), $member)]);
    }

    public function act(Request $request, string $organisation, string $programme, string $action): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $member = $this->programmes->member($request->user(), $organisation);
        $moved = $this->programmes->act($member, $programme, $action, isset($data['note']) ? SaveTalentProfileRequest::plainText($data['note']) : null);

        return response()->json(['data' => $this->present->full($moved->fresh('topics'), $member)]);
    }

    public function destroy(Request $request, string $organisation, string $programme): JsonResponse
    {
        $this->programmes->delete($this->programmes->member($request->user(), $organisation), $programme);

        return response()->json(null, 204);
    }

    public function addManager(Request $request, string $organisation, string $programme): JsonResponse
    {
        $data = $request->validate(['member_id' => ['required', 'uuid']]);
        $member = $this->programmes->member($request->user(), $organisation);
        $this->programmes->addManager($member, $programme, $data['member_id']);

        return $this->show($request, $organisation, $programme);
    }

    public function removeManager(Request $request, string $organisation, string $programme, string $manager): JsonResponse
    {
        $this->programmes->removeManager($this->programmes->member($request->user(), $organisation), $programme, $manager);

        return $this->show($request, $organisation, $programme);
    }

    public function inviteMentor(Request $request, string $organisation, string $programme): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'uuid']]);
        $this->programmes->inviteMentor($this->programmes->member($request->user(), $organisation), $programme, $data['user_id']);

        return $this->show($request, $organisation, $programme)->setStatusCode(201);
    }

    public function endMentor(Request $request, string $organisation, string $programme, string $mentor): JsonResponse
    {
        $this->programmes->endMentorByManager($this->programmes->member($request->user(), $organisation), $programme, $mentor);

        return $this->show($request, $organisation, $programme);
    }

    /** An application, with the shared YTP profile while it is open (each opening recorded, K4 pattern). */
    public function application(Request $request, string $organisation, string $programme, string $application): JsonResponse
    {
        $member = $this->programmes->member($request->user(), $organisation);
        $found = $this->participants->application($member, $programme, $application);
        $profile = null;
        if ($this->participants->profileOpen($found)) {
            $profile = $this->sharedProfile($found, $request->user()->id, $member->organisation_id);
        }

        return response()->json(['data' => $this->present->applicationForOrganisation($found) + ['talent_profile' => $profile]]);
    }

    public function decide(Request $request, string $organisation, string $programme, string $application, string $decision): JsonResponse
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:500']]);
        $member = $this->programmes->member($request->user(), $organisation);
        $this->participants->decide($member, $programme, $application, $decision === 'accept', isset($data['message']) ? SaveTalentProfileRequest::plainText($data['message']) : null);

        return $this->show($request, $organisation, $programme);
    }

    /** A participant, with the mentors a coordinator may offer them to. */
    public function member(Request $request, string $organisation, string $programme, string $member): JsonResponse
    {
        $viewer = $this->programmes->member($request->user(), $organisation);
        $found = $this->participants->member($viewer, $programme, $member);
        $offerable = $found->status === Member::WAITING && $this->organisations->has($viewer, Key::COORDINATOR)
            ? $this->participants->offerableMentors($found->programme, $found) : collect();

        return response()->json(['data' => $this->present->member($found) + [
            'statement' => $found->application?->statement,
            'offerable_mentors' => $offerable->map(fn ($u) => ['user_id' => $u->id, 'name' => $u->full_name])->values(),
        ]]);
    }

    public function offer(Request $request, string $organisation, string $programme, string $member): JsonResponse
    {
        $data = $request->validate(['mentor_id' => ['required', 'uuid']]);
        $this->participants->offer($this->programmes->member($request->user(), $organisation), $programme, $member, $data['mentor_id']);

        return $this->show($request, $organisation, $programme);
    }

    public function removeMember(Request $request, string $organisation, string $programme, string $member): JsonResponse
    {
        $request->merge(['reason' => is_string($request->input('reason')) ? SaveTalentProfileRequest::plainText($request->input('reason')) : $request->input('reason')]);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->participants->remove($this->programmes->member($request->user(), $organisation), $programme, $member, $data['reason']);

        return $this->show($request, $organisation, $programme);
    }

    /* The mentor ------------------------------------------------------------------------------- */

    public function mentorView(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'invitations' => $this->programmes->forMentor($user)->map(fn (ProgrammeMentor $r) => $this->present->invitation($r))->values(),
            'offers' => $this->participants->offersFor($user)->map(fn (Member $m) => $this->present->offer($m))->values(),
        ]]);
    }

    public function answerInvitation(Request $request, string $invitation, string $answer): JsonResponse
    {
        if ($answer === 'leave') {
            $this->programmes->leaveAsMentor($request->user(), $invitation);
        } else {
            $this->programmes->answerInvitation($request->user(), $invitation, $answer === 'accept');
        }

        return $this->mentorView($request);
    }

    public function answerOffer(Request $request, string $member, string $answer): JsonResponse
    {
        if ($answer === 'accept') {
            $mentorship = $this->participants->acceptOffer($request->user(), $member);

            return response()->json(['data' => ['mentorship_id' => $mentorship->id]], 201);
        }
        $this->participants->declineOffer($request->user(), $member);

        return $this->mentorView($request);
    }

    /* The applicant ---------------------------------------------------------------------------- */

    public function discover(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'topic' => ['nullable', 'uuid'], 'organisation' => ['nullable', 'uuid'],
            'open' => ['nullable', 'boolean'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $this->discovery->requireDeclaration($request->user());
        $query = $this->listed()->with(['organisation:id,name', 'topics']);
        if (! empty($filters['topic'])) {
            $query->whereHas('topics', fn ($q) => $q->whereKey($filters['topic']));
        }
        if (! empty($filters['organisation'])) {
            $query->where('organisation_id', $filters['organisation']);
        }
        if (! empty($filters['open'])) {
            $query->where('status', Programme::OPEN);
        }
        if (! empty($filters['q'])) {
            $like = '%'.addcslashes(mb_strtolower((string) $filters['q']), '%_\\').'%';
            $query->where(fn ($q) => $q->whereRaw('lower(title) like ?', [$like])->orWhereRaw('lower(summary) like ?', [$like]));
        }
        $page = $query->orderByRaw("CASE status WHEN 'applications_open' THEN 0 WHEN 'published' THEN 1 ELSE 2 END")->orderBy('applications_close_on')->orderBy('id')
            ->paginate(Discovery::PER_PAGE);

        return response()->json([
            'data' => collect($page->items())->map(fn (Programme $p) => $this->present->card($p))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function programme(Request $request, string $programme): JsonResponse
    {
        $this->discovery->requireDeclaration($request->user());
        $found = $this->listed()->with(['organisation:id,name', 'topics'])->whereKey($programme)->first();
        abort_if($found === null, 404);

        return response()->json(['data' => $this->present->detail($found, $request->user()) + [
            'has_talent_profile' => TalentProfile::where('user_id', $request->user()->id)->exists(),
        ]]);
    }

    public function apply(Request $request, string $programme): JsonResponse
    {
        if (is_string($request->input('statement'))) {
            $request->merge(['statement' => SaveTalentProfileRequest::plainText($request->input('statement'))]);
        }
        $data = $request->validate([
            'statement' => ['required', 'string', 'min:20', 'max:2000'],
            'eligibility_confirmed' => ['accepted'],
            'share_talent_profile' => ['sometimes', 'boolean'],
        ], [
            'eligibility_confirmed.accepted' => 'You must confirm that you meet the requirements under "Who can apply".',
            'statement.min' => 'Write at least 20 characters about why you want to take part.',
        ]);
        $this->discovery->requireDeclaration($request->user());
        $application = $this->participants->apply($request->user(), $programme, $data);

        return response()->json(['data' => $this->present->forApplicant($application->fresh('programme.organisation'))], 201);
    }

    public function applications(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->participants->applicationsOf($request->user())->map(fn (Application $a) => $this->present->forApplicant($a))->values(),
            'limits' => ['max_waiting' => Application::MAX_WAITING_PER_PERSON, 'confirm_days' => Application::CONFIRM_DAYS]]);
    }

    public function applicantAction(Request $request, string $application, string $action): JsonResponse
    {
        match ($action) {
            'withdraw' => $this->participants->withdraw($request->user(), $application),
            'confirm' => $this->participants->confirm($request->user(), $application),
            'leave' => $this->participants->leave($request->user(), $application),
        };
        $found = Application::with('programme.organisation')->whereKey($application)->where('applicant_id', $request->user()->id)->firstOrFail();

        return response()->json(['data' => $this->present->forApplicant($found)]);
    }

    /* Helpers ---------------------------------------------------------------------------------- */

    /** Programmes mentees may find: listed, of a visible organisation that offers mentorship (J2, J3). */
    /** @return Builder<Programme> */
    private function listed(): Builder
    {
        return Programme::query()->whereIn('status', Programme::LISTED)->whereNull('moderation_hidden_at')
            ->whereIn('organisation_id', $this->discovery->organisations()->where('mentorship_mode', 'offers')->select('organisations.id'));
    }

    /** Members holding the programme manager key, for the "add a manager" choice. @return list<array<string, string>> */
    private function managerCandidates(string $organisationId): array
    {
        return OrganisationMember::with('user:id,first_name,last_name')->where('organisation_id', $organisationId)
            ->whereIn('id', Key::where('permission', Key::PROGRAMME_MANAGER)->select('organisation_member_id'))->get()
            ->map(fn ($m) => ['member_id' => $m->id, 'name' => (string) $m->user?->full_name])->values()->all();
    }

    /** @return array<string, mixed> */
    private function details(Request $request): array
    {
        foreach (['title', 'summary', 'description', 'objectives'] as $text) {
            if (is_string($request->input($text))) {
                $request->merge([$text => SaveTalentProfileRequest::plainText($request->input($text))]);
            }
        }
        if (is_array($request->input('eligibility'))) {
            $request->merge(['eligibility' => array_values(array_filter(array_map(fn ($e) => is_string($e) ? trim(SaveTalentProfileRequest::plainText($e)) : $e,
                $request->input('eligibility')), fn ($e) => $e !== ''))]);
        }
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'summary' => ['required', 'string', 'min:10', 'max:300'],
            'description' => ['required', 'string', 'min:30', 'max:4000'],
            'objectives' => ['nullable', 'string', 'max:1000'],
            'eligibility' => ['present', 'array', 'max:'.Programme::MAX_ELIGIBILITY], 'eligibility.*' => ['string', 'max:200'],
            'admission' => ['required', Rule::in(Programme::ADMISSIONS)],
            'places' => ['required', 'integer', 'min:1', 'max:'.Programme::MAX_PLACES],
            'per_mentor_limit' => ['nullable', 'integer', 'min:1', 'max:20'],
            'applications_open_on' => ['required', 'date_format:Y-m-d'],
            'applications_close_on' => ['required', 'date_format:Y-m-d'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
            'topics' => ['required', 'array', 'min:1', 'max:'.Programme::MAX_TOPICS], 'topics.*' => ['uuid'],
        ]);
        $data['objectives'] = ($data['objectives'] ?? null) ?: null;
        $data['per_mentor_limit'] = $data['per_mentor_limit'] ?? null;

        return $data;
    }

    /** @return array<string, mixed>|null */
    private function sharedProfile(Application $application, string $viewerId, string $organisationId): ?array
    {
        $profile = $this->requests->talentProfile($application->applicant_id);
        if ($profile === null) {
            return null;
        }
        MentorshipProfileView::create(['programme_application_id' => $application->id, 'viewer_id' => $viewerId, 'organisation_id' => $organisationId, 'viewed_at' => now()]);

        return $profile;
    }
}
