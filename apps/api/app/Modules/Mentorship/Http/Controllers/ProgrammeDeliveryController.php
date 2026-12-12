<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\MentorshipMaterial as Material;
use App\Modules\Mentorship\Models\MentorshipProgramme as Programme;
use App\Modules\Mentorship\Models\MentorshipProgrammeAnnouncement as Announcement;
use App\Modules\Mentorship\Models\MentorshipProgrammeContribution as Contribution;
use App\Modules\Mentorship\Models\MentorshipProgrammeMilestoneTemplate as Template;
use App\Modules\Mentorship\Models\MentorshipProgrammeResource as Resource;
use App\Modules\Mentorship\Models\MentorshipProgrammeSupporter as Supporter;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant as Participant;
use App\Modules\Mentorship\Services\Announcements;
use App\Modules\Mentorship\Services\ProgrammeDashboard;
use App\Modules\Mentorship\Services\ProgrammeDelivery;
use App\Modules\Mentorship\Services\ProgrammePresenter;
use App\Modules\Mentorship\Services\Programmes;
use App\Modules\Mentorship\Services\ProgrammeSessions;
use App\Modules\Mentorship\Services\ProgrammeSupporters;
use App\Modules\Mentorship\Services\WorkPresenter;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Running a programme (M7.7b, M7_7_PLAN §4.5, D-179, P10 to P14): resources, programme sessions, suggested
 * milestones, supporters and their link contributions, and the dashboard. Organisation routes reuse the M7.3
 * key checks (404 for non-members, 403 without the key; a programme a manager does not manage is 404 to them
 * unless an administrator or coordinator sees it). Supporters see only their own rows.
 */
class ProgrammeDeliveryController extends Controller
{
    public function __construct(
        private readonly Programmes $programmes,
        private readonly ProgrammeDelivery $delivery,
        private readonly ProgrammeSessions $sessions,
        private readonly ProgrammeSupporters $supporters,
        private readonly ProgrammeDashboard $dashboard,
        private readonly ProgrammePresenter $present,
        private readonly WorkPresenter $work,
        private readonly Announcements $announcements,
    ) {}

    /* The programme's organisation ------------------------------------------------------------------- */

    /** Everything the programme page needs for running it; choices to add only for its managers. */
    public function delivery(Request $request, string $organisation, string $programme): JsonResponse
    {
        $member = $this->programmes->member($request->user(), $organisation);
        $found = $this->programmes->find($member, $programme);
        $manages = $this->programmes->manages($member, $found);
        $invitable = $manages ? $this->sessions->invitable($found, $request->user()) : null;

        return response()->json(['data' => [
            'you_manage' => $manages,
            'resources' => $this->delivery->resources($found)->map(fn (Resource $r) => $this->resource($r))->values(),
            'resource_options' => $manages ? $this->delivery->resourceOptions($found) : null,
            'templates' => $this->delivery->templates($found)->map(fn (Template $t) => $this->template($t))->values(),
            'sessions' => $this->sessions->forProgramme($found)->map(fn (Session $s) => $this->sessionRow($s, $request->user()))->values(),
            'session_invitees' => $invitable === null ? null : [
                'participants' => $invitable['participants']->map(fn (array $p) => ['member_id' => $p['member_id'], 'name' => $p['name']])->values(),
                'mentors' => $invitable['mentors']->count(),
            ],
            'supporters' => $this->supporters->forProgramme($found)->map(fn (Supporter $s) => $this->supporter($s))->values(),
            // M7.8b (Q13): announcements with who posted them and to whom; only the programme's managers post.
            'announcements' => $this->announcements->forProgramme($found)->map(fn (Announcement $a) => $this->present->announcement($a, true))->values(),
            'can_announce' => $manages && in_array($found->status, Announcements::POSTABLE, true),
            'limits' => ['resources' => Resource::MAX_PER_PROGRAMME, 'templates' => Template::MAX_PER_PROGRAMME, 'session_people' => Session::PROGRAMME_MAX,
                'upcoming_sessions' => Session::PROGRAMME_MAX_UPCOMING, 'supporters' => Supporter::MAX_PER_PROGRAMME, 'durations' => Session::DURATIONS,
                'announcements_per_day' => Announcement::PER_DAY, 'announcement_length' => Announcement::MAX_LENGTH],
        ]]);
    }

    public function attachResource(Request $request, string $organisation, string $programme): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['module', 'material'])], 'item_id' => ['required', 'uuid']]);
        $this->delivery->attach($this->programmes->member($request->user(), $organisation), $programme, $data['kind'], $data['item_id']);

        return $this->delivery($request, $organisation, $programme)->setStatusCode(201);
    }

    public function removeResource(Request $request, string $organisation, string $programme, string $resource): JsonResponse
    {
        $this->delivery->remove($this->programmes->member($request->user(), $organisation), $programme, $resource);

        return $this->delivery($request, $organisation, $programme);
    }

    public function saveTemplate(Request $request, string $organisation, string $programme, ?string $template = null): JsonResponse
    {
        foreach (['title', 'done_means'] as $text) {
            if (is_string($request->input($text))) {
                $request->merge([$text => SaveTalentProfileRequest::plainText($request->input($text))]);
            }
        }
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:150'], 'done_means' => ['nullable', 'string', 'max:500'],
            'suggested_week' => ['nullable', 'integer', 'min:1', 'max:78'],
        ]);
        $this->delivery->saveTemplate($this->programmes->member($request->user(), $organisation), $programme, $template, $data);

        return $this->delivery($request, $organisation, $programme)->setStatusCode($template === null ? 201 : 200);
    }

    public function templateAction(Request $request, string $organisation, string $programme, string $template, string $action): JsonResponse
    {
        $member = $this->programmes->member($request->user(), $organisation);
        if ($action === 'archive') {
            $this->delivery->archiveTemplate($member, $programme, $template);
        } else {
            $this->delivery->moveTemplate($member, $programme, $template, $action);
        }

        return $this->delivery($request, $organisation, $programme);
    }

    public function createSession(Request $request, string $organisation, string $programme): JsonResponse
    {
        $found = $this->sessions->forManager($this->programmes->member($request->user(), $organisation), $programme);
        [, $warning] = $this->sessions->create($request->user(), $found, $this->sessionData($request));

        return response()->json($this->delivery($request, $organisation, $programme)->getData(true) + ['online_only_warning' => $warning], 201);
    }

    /** M7.8b (Q13): a one-way announcement to the participants, the mentors or both. */
    public function announce(Request $request, string $organisation, string $programme): JsonResponse
    {
        if (is_string($request->input('body'))) {
            $request->merge(['body' => SaveTalentProfileRequest::plainText($request->input('body'))]);
        }
        $data = $request->validate([
            'audience' => ['required', Rule::in(Announcement::AUDIENCES)],
            'body' => ['required', 'string', 'max:'.Announcement::MAX_LENGTH],
        ], ['body.required' => 'Write the announcement first.', 'audience.required' => 'Choose who the announcement is for.']);
        $this->announcements->post($this->programmes->member($request->user(), $organisation), $programme, $data['audience'], $data['body']);

        return $this->delivery($request, $organisation, $programme)->setStatusCode(201);
    }

    public function supporterCandidates(Request $request, string $organisation, string $programme): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $found = $this->programmes->managed($this->programmes->member($request->user(), $organisation), $programme, false);

        return response()->json(['data' => $this->supporters->candidates($found, $data['q'] ?? null)->map(fn ($o) => ['id' => $o->id, 'name' => $o->name])->values()]);
    }

    public function inviteSupporter(Request $request, string $organisation, string $programme): JsonResponse
    {
        $data = $request->validate(['organisation_id' => ['required', 'uuid']]);
        $this->supporters->invite($this->programmes->member($request->user(), $organisation), $programme, $data['organisation_id']);

        return $this->delivery($request, $organisation, $programme)->setStatusCode(201);
    }

    public function endSupporter(Request $request, string $organisation, string $programme, string $supporter): JsonResponse
    {
        $this->supporters->endByProgramme($this->programmes->member($request->user(), $organisation), $programme, $supporter);

        return $this->delivery($request, $organisation, $programme);
    }

    public function programmeDashboard(Request $request, string $organisation, string $programme): JsonResponse
    {
        return response()->json(['data' => $this->dashboard->programme($this->programmes->member($request->user(), $organisation), $programme)]);
    }

    public function organisationDashboard(Request $request, string $organisation): JsonResponse
    {
        return response()->json(['data' => $this->dashboard->organisation($this->programmes->member($request->user(), $organisation))]);
    }

    /** Content managers review links offered by supporters. */
    public function contributions(Request $request, string $organisation): JsonResponse
    {
        $member = $this->programmes->member($request->user(), $organisation);

        return response()->json(['data' => $this->supporters->forReview($member)->map(fn (Contribution $c) => $this->contribution($c) + [
            'programme' => ['id' => $c->programme_id, 'title' => $c->programme?->title], 'supporter' => $c->organisation?->name,
        ])->values()]);
    }

    public function reviewContribution(Request $request, string $organisation, string $contribution, string $decision): JsonResponse
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:500']]);
        $this->supporters->review($this->programmes->member($request->user(), $organisation), $contribution, $decision === 'accept',
            isset($data['message']) ? SaveTalentProfileRequest::plainText($data['message']) : null);

        return $this->contributions($request, $organisation);
    }

    /* The supporting organisation -------------------------------------------------------------------- */

    public function supported(Request $request, string $organisation): JsonResponse
    {
        $member = $this->programmes->member($request->user(), $organisation);
        $rows = $this->supporters->forSupporter($member);

        return response()->json(['data' => $rows->map(fn (Supporter $s) => $this->supporter($s) + [
            'programme' => $s->programme === null ? null : $this->present->card($s->programme) + [
                'description' => $s->programme->description, 'objectives' => $s->programme->objectives,
            ],
            'contributions' => $s->status === Supporter::ACTIVE || $s->status === Supporter::ENDED
                ? $this->supporters->contributionsOf($member->organisation_id, $s->programme_id)->map(fn (Contribution $c) => $this->contribution($c))->values() : [],
        ])->values(), 'meta' => ['usages' => Material::USAGES, 'max_waiting' => Contribution::MAX_WAITING]]);
    }

    public function answerSupport(Request $request, string $organisation, string $supporter, string $answer): JsonResponse
    {
        $member = $this->programmes->member($request->user(), $organisation);
        if ($answer === 'end') {
            $this->supporters->endBySupporter($member, $supporter);
        } else {
            if (is_string($request->input('statement'))) {
                $request->merge(['statement' => SaveTalentProfileRequest::plainText($request->input('statement'))]);
            }
            $data = $request->validate(['statement' => ['nullable', 'string', 'max:500'], 'sponsored_places' => ['nullable', 'integer', 'min:0', 'max:500']]);
            $this->supporters->answer($member, $supporter, $answer === 'accept', $data['statement'] ?? null, $data['sponsored_places'] ?? null);
        }

        return $this->supported($request, $organisation);
    }

    public function contribute(Request $request, string $organisation, string $supporter): JsonResponse
    {
        foreach (['title', 'description', 'licence'] as $text) {
            if (is_string($request->input($text))) {
                $request->merge([$text => SaveTalentProfileRequest::plainText($request->input($text))]);
            }
        }
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:150'], 'description' => ['nullable', 'string', 'max:1000'],
            'url' => ['required', 'string', 'max:500'], 'usage' => ['required', Rule::in(Material::USAGES)],
            'licence' => ['nullable', 'required_if:usage,open_licence', 'string', 'max:150'],
        ]);
        $this->supporters->contribute($this->programmes->member($request->user(), $organisation), $supporter, $data);

        return $this->supported($request, $organisation)->setStatusCode(201);
    }

    /* The programme mentor ---------------------------------------------------------------------------- */

    /** A programme mentor's view of one programme's sessions, with who they may invite. */
    public function mentorSessions(Request $request, string $programme): JsonResponse
    {
        $found = $this->sessions->forMentor($request->user(), $programme);
        $invitable = $this->sessions->invitable($found, $request->user());

        return response()->json(['data' => [
            'programme' => ['id' => $found->id, 'title' => $found->title, 'status' => $found->status],
            'sessions' => $this->sessions->forProgramme($found)->map(fn (Session $s) => $this->sessionRow($s, $request->user()))->values(),
            'session_invitees' => [
                'participants' => $invitable['participants']->map(fn (array $p) => ['member_id' => $p['member_id'], 'name' => $p['name']])->values(),
                'mentors' => $invitable['mentors']->count(),
            ],
            'limits' => ['session_people' => Session::PROGRAMME_MAX, 'durations' => Session::DURATIONS],
        ]]);
    }

    public function mentorCreateSession(Request $request, string $programme): JsonResponse
    {
        $found = $this->sessions->forMentor($request->user(), $programme);
        [, $warning] = $this->sessions->create($request->user(), $found, $this->sessionData($request));

        return response()->json($this->mentorSessions($request, $programme)->getData(true) + ['online_only_warning' => $warning], 201);
    }

    /** The mentor adopts a suggested milestone into a goal (P12). */
    public function adopt(Request $request, string $goal): JsonResponse
    {
        $data = $request->validate(['template_id' => ['required', 'uuid']]);
        $milestone = $this->delivery->adopt($request->user(), $goal, $data['template_id']);

        return response()->json(['data' => ['id' => $milestone->id, 'mentorship_id' => $milestone->mentorship_id]], 201);
    }

    /* Helpers ----------------------------------------------------------------------------------------- */

    /** @return array<string, mixed> */
    private function sessionData(Request $request): array
    {
        foreach (['title', 'objectives'] as $text) {
            if (is_string($request->input($text))) {
                $request->merge([$text => SaveTalentProfileRequest::plainText($request->input($text))]);
            }
        }

        return $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:120'], 'objectives' => ['nullable', 'string', 'max:500'],
            'starts_at' => ['required', 'date'], 'duration_minutes' => ['required', 'integer', Rule::in(Session::DURATIONS)],
            'audience' => ['required', Rule::in(['all', 'chosen'])],
            'member_ids' => ['required_if:audience,chosen', 'array', 'max:'.(Session::PROGRAMME_MAX - 1)], 'member_ids.*' => ['uuid', 'distinct'],
            'include_mentors' => ['sometimes', 'boolean'],
        ]);
    }

    /** A programme session in a list: the organiser and the counts, never other participants' names or the link. @return array<string, mixed> */
    private function sessionRow(Session $s, User $viewer): array
    {
        $people = Participant::where('session_id', $s->id)->where('response', '<>', 'removed')->get(['user_id', 'response', 'role']);

        return [
            'id' => $s->id, 'title' => $s->title, 'starts_at' => $s->starts_at->toIso8601ZuluString(), 'ends_at' => $s->ends_at->toIso8601ZuluString(),
            'duration_minutes' => $s->duration_minutes, 'status' => $s->status,
            'organiser' => $s->organiser_id === null ? 'Deleted account' : User::whereKey($s->organiser_id)->first(['id', 'first_name', 'last_name'])?->full_name,
            'organised_by_you' => $s->organiser_id === $viewer->id,
            'invited' => $people->where('role', Participant::PARTICIPANT)->count(),
            'attending' => $people->where('role', Participant::PARTICIPANT)->where('response', 'accepted')->count(),
            'you_take_part' => $people->contains('user_id', $viewer->id),
        ];
    }

    /** @return array<string, mixed> */
    private function resource(Resource $r): array
    {
        return [
            'id' => $r->id, 'kind' => $r->module_id !== null ? 'module' : 'material',
            'title' => $r->module?->title ?? $r->material?->title ?? 'Deleted item',
            'item_status' => $r->module?->status ?? $r->material?->status, 'added_at' => $r->added_at->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    private function template(Template $t): array
    {
        return ['id' => $t->id, 'title' => $t->title, 'done_means' => $t->done_means, 'suggested_week' => $t->suggested_week, 'position' => $t->position];
    }

    /** @return array<string, mixed> */
    private function supporter(Supporter $s): array
    {
        return [
            'id' => $s->id, 'organisation' => ['id' => $s->organisation_id, 'name' => $s->organisation?->name], 'status' => $s->status,
            'statement' => $s->statement, 'sponsored_places' => $s->sponsored_places, 'invited_at' => $s->invited_at->toIso8601ZuluString(),
            'responded_at' => $s->responded_at?->toIso8601ZuluString(), 'ended_at' => $s->ended_at?->toIso8601ZuluString(), 'ended_side' => $s->ended_side,
        ];
    }

    /** @return array<string, mixed> */
    private function contribution(Contribution $c): array
    {
        return [
            'id' => $c->id, 'title' => $c->title, 'description' => $c->description, 'url' => $c->url, 'usage' => $c->usage, 'licence' => $c->licence,
            'status' => $c->status, 'review_message' => $c->review_message, 'submitted_at' => $c->created_at->toIso8601ZuluString(),
            'reviewed_at' => $c->reviewed_at?->toIso8601ZuluString(),
        ];
    }
}
