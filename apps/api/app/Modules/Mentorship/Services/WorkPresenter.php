<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipActionItem as Action;
use App\Modules\Mentorship\Models\MentorshipAgendaItem as AgendaItem;
use App\Modules\Mentorship\Models\MentorshipAgreement as Agreement;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMilestone as Milestone;
use App\Modules\Mentorship\Models\MentorshipNoticeFailure;
use App\Modules\Mentorship\Models\MentorshipProgramme;
use App\Modules\Mentorship\Models\MentorshipProgrammeMilestoneTemplate as Template;
use App\Modules\Mentorship\Models\MentorshipReflection as Reflection;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant as Participant;
use App\Modules\Mentorship\Models\MentorshipSharedNote as SharedNote;
use Illuminate\Support\Collection;

/**
 * What the mentor and the mentee see of their work together (M7.5a, D-161). The meeting link appears only in
 * `sessionDetail`, and only for a participant who has accepted (M7_PLAN §4.4); lists say whether a link is
 * there. Times are UTC (ISO 8601); screens show them in the viewer's zone.
 */
class WorkPresenter
{
    public function __construct(private readonly RequestPresenter $requests, private readonly Agreements $agreements) {}

    /** @return array<string, mixed> */
    public function mentorship(User $viewer, Mentorship $mentorship): array
    {
        $mentorship->loadMissing(['mentor', 'mentee', 'organisation', 'request.topics']);
        $current = $this->agreements->current($mentorship);
        $open = $this->agreements->open($mentorship);
        $goals = MentorshipGoal::with('milestones')->where('mentorship_id', $mentorship->id)->orderBy('position')->orderBy('created_at')->get();
        $sessions = Session::where('mentorship_id', $mentorship->id)->orderBy('starts_at')->limit(200)->get();
        $isMentee = $mentorship->mentee_id === $viewer->id;

        return $this->requests->mentorship($viewer, $mentorship) + [
            'agreement' => $current ? $this->agreement($current, $mentorship, $viewer) : null,
            'proposal' => $open ? $this->agreement($open, $mentorship, $viewer) : null,
            'agreement_history' => Agreement::where('mentorship_id', $mentorship->id)->whereIn('status', [Agreement::SUPERSEDED])
                ->orderByDesc('version')->get()->map(fn (Agreement $a) => [
                    'version' => $a->version, 'frequency' => $a->frequency, 'expected_months' => $a->expected_months, 'goals' => $a->goals,
                    'accepted_at' => collect([$a->mentor_accepted_at, $a->mentee_accepted_at])->filter()->max()?->toIso8601ZuluString(),
                ])->values(),
            'goals' => $goals->map(fn (MentorshipGoal $g) => $this->goal($g, $mentorship, $viewer))->values(),
            'upcoming' => $sessions->filter(fn (Session $s) => $s->isUpcoming())->map(fn (Session $s) => $this->session($s, $mentorship, $viewer))->values(),
            'past' => $sessions->reject(fn (Session $s) => $s->isUpcoming())->sortByDesc('starts_at')->map(fn (Session $s) => $this->session($s, $mentorship, $viewer))->values(),
            'can' => array_values(array_filter([
                $mentorship->status === Mentorship::ACTIVE ? 'pause' : null,
                $mentorship->status === Mentorship::PAUSED ? 'resume' : null,
                $mentorship->isOpen() ? 'end' : null,
                $mentorship->isOpen() && ($current !== null || $mentorship->mentor_id === $viewer->id) ? 'propose-agreement' : null,
                $mentorship->status === Mentorship::ACTIVE && $isMentee ? 'book' : null,
                $mentorship->status === Mentorship::ACTIVE ? 'propose-session' : null,
            ])),
            'session_minutes' => (int) (MentorProfile::where('user_id', $mentorship->mentor_id)->value('session_minutes') ?? 60),
            'default_ground_rules' => Agreement::DEFAULT_GROUND_RULES,
            // M7.6a: library items shared into this mentorship (N5, N6, N12).
            'materials' => app(Library::class)->forMentorship($viewer, $mentorship),
            // M7.6b: assigned modules (the mentor sees only answers the mentee chose to share, N8).
            'modules' => app(Modules::class)->forMentorship($viewer, $mentorship),
            // M7.5b: action items, and reflections (the mentee sees all of theirs; the mentor only shared ones).
            'actions' => Action::where('mentorship_id', $mentorship->id)->orderByRaw('done_at IS NOT NULL')->orderBy('due_on')->orderBy('created_at')->get()
                ->map(fn (Action $a) => [
                    'id' => $a->id, 'title' => $a->title, 'owner' => $a->owner, 'mine' => $a->owner === ($isMentee ? 'mentee' : 'mentor'),
                    'due_on' => $a->due_on?->toDateString(), 'done_at' => $a->done_at?->toIso8601ZuluString(), 'session_id' => $a->session_id,
                ])->values(),
            'reflections' => Reflection::where('mentorship_id', $mentorship->id)->when(! $isMentee, fn ($q) => $q->where('shared', true))->orderByDesc('created_at')->get()
                ->map(fn (Reflection $r) => [
                    'id' => $r->id, 'body' => $r->body, 'shared' => $r->shared, 'session_id' => $r->session_id,
                    'created_at' => $r->created_at->toIso8601ZuluString(), 'yours' => $isMentee,
                ])->values(),
            'tools' => array_values(array_filter([
                $mentorship->isOpen() ? 'add-action' : null,
                $isMentee ? 'reflect' : null,
                ! $mentorship->isOpen() ? 'summary' : null,
            ])),
            // M7.7b (P12): the programme's suggested milestones, for the mentor to adopt into a goal.
            'suggested_milestones' => $this->suggestions($mentorship, $viewer, $goals),
            // M7.7b (§4.17): what the programme's organisation sees of a programme mentorship.
            'programme_transparency' => $mentorship->programme_id === null ? null : self::PROGRAMME_TRANSPARENCY,
        ];
    }

    public const PROGRAMME_TRANSPARENCY = 'This mentorship is part of a programme. The programme\'s managers see its state, the number of sessions held and missed, '
        .'milestone progress, modules completed and when you were last active. They never see your notes, agendas, reflections, messages or answers.';

    /**
     * Templates of the mentorship's programme, for its mentor while it is open; each says whether it is already
     * adopted here (a milestone that is not dropped records it).
     *
     * @param  Collection<int, MentorshipGoal>  $goals
     * @return list<array<string, mixed>>
     */
    private function suggestions(Mentorship $mentorship, User $viewer, $goals): array
    {
        if ($mentorship->programme_id === null || $mentorship->mentor_id !== $viewer->id || ! $mentorship->isOpen()) {
            return [];
        }
        $adopted = Milestone::where('mentorship_id', $mentorship->id)->whereNotNull('template_id')->where('status', '<>', Milestone::DROPPED)->pluck('template_id')->all();

        return Template::where('programme_id', $mentorship->programme_id)->whereNull('archived_at')->orderBy('position')->orderBy('created_at')->limit(50)->get()
            ->map(fn (Template $t) => [
                'id' => $t->id, 'title' => $t->title, 'done_means' => $t->done_means, 'suggested_week' => $t->suggested_week,
                'adopted' => in_array($t->id, $adopted, true),
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    public function agreement(Agreement $agreement, Mentorship $mentorship, User $viewer): array
    {
        $viewerIsMentor = $mentorship->mentor_id === $viewer->id;

        return [
            'id' => $agreement->id,
            'version' => $agreement->version,
            'status' => $agreement->status,
            'frequency' => $agreement->frequency,
            'communication' => $agreement->communication,
            'expected_months' => $agreement->expected_months,
            'ground_rules' => $agreement->ground_rules,
            'goals' => $agreement->goals,
            'proposed_by_you' => $agreement->proposed_by === $viewer->id,
            'you_accepted' => ($viewerIsMentor ? $agreement->mentor_accepted_at : $agreement->mentee_accepted_at) !== null,
            'other_accepted' => ($viewerIsMentor ? $agreement->mentee_accepted_at : $agreement->mentor_accepted_at) !== null,
            'change_request' => $agreement->change_request,
            'proposed_at' => $agreement->created_at->toIso8601ZuluString(),
            'can_answer' => $mentorship->isOpen() && $agreement->status === Agreement::PROPOSED && $agreement->proposed_by !== $viewer->id,
        ];
    }

    /** @return array<string, mixed> */
    public function goal(MentorshipGoal $goal, Mentorship $mentorship, User $viewer): array
    {
        $milestones = $goal->milestones;
        $counted = $milestones->whereNotIn('status', [Milestone::DROPPED, Milestone::SUGGESTED]);

        return [
            'id' => $goal->id,
            'title' => $goal->title,
            'description' => $goal->description,
            'status' => $goal->status,
            'progress' => ['achieved' => $counted->where('status', Milestone::ACHIEVED)->count(), 'total' => $counted->count()],
            'milestones' => $milestones->map(fn (Milestone $m) => $this->milestone($m, $mentorship, $viewer))->values(),
            'can_add' => $mentorship->isOpen() && $goal->status === MentorshipGoal::ACTIVE && $milestones->where('status', '<>', Milestone::DROPPED)->count() < Milestone::MAX_PER_GOAL,
        ];
    }

    /** @return array<string, mixed> */
    public function milestone(Milestone $milestone, Mentorship $mentorship, User $viewer): array
    {
        return [
            'id' => $milestone->id,
            'goal_id' => $milestone->goal_id,
            'title' => $milestone->title,
            'done_means' => $milestone->done_means,
            'due_on' => $milestone->due_on?->toDateString(),
            'status' => $milestone->status,
            'marked_done_by' => $milestone->marked_done_by === null ? null : ($milestone->marked_done_by === $mentorship->mentor_id ? 'mentor' : 'mentee'),
            'done_note' => $milestone->done_note,
            'confirmed_at' => $milestone->confirmed_at?->toIso8601ZuluString(),
            'acknowledged' => $milestone->acknowledged_at !== null,
            'drop_reason' => $milestone->drop_reason,
            'suggested_by_mentee' => $milestone->created_by !== null && $milestone->created_by === $mentorship->mentee_id,
            'from_programme' => $milestone->template_id !== null,
            'can' => Milestones::allowed($milestone, $mentorship, $viewer->id),
            // M7.6a (N10): file and link evidence, at most 3.
            'evidence' => $evidence = MilestoneEvidence::forMilestone($milestone, $mentorship, $viewer->id),
            'can_add_evidence' => $mentorship->isOpen() && count($evidence) < 3
                && ! in_array($milestone->status, [Milestone::DROPPED, Milestone::SUGGESTED], true),
        ];
    }

    /** A session in a list: never the meeting link. @return array<string, mixed> */
    public function session(Session $session, ?Mentorship $mentorship, User $viewer, ?string $response = null): array
    {
        if (in_array($session->kind, Session::MANY, true) && $response === null) {
            $response = Participant::where('session_id', $session->id)->where('user_id', $viewer->id)->value('response');
        }

        return [
            'id' => $session->id,
            'mentorship_id' => $session->mentorship_id,
            'programme_id' => $session->programme_id,
            'kind' => $session->kind,
            'title' => $session->title,
            'starts_at' => $session->starts_at->toIso8601ZuluString(),
            'ends_at' => $session->ends_at->toIso8601ZuluString(),
            'duration_minutes' => $session->duration_minutes,
            'status' => $session->status,
            'booked' => $session->booked,
            'has_link' => $session->meeting_link !== null,
            'proposed_by_you' => $session->proposed_by === $viewer->id,
            'reschedule' => $session->reschedule_starts_at === null ? null : [
                'starts_at' => $session->reschedule_starts_at->toIso8601ZuluString(), 'duration_minutes' => $session->reschedule_duration,
                'by_you' => $session->reschedule_by === $viewer->id,
            ],
            'cancellation' => $session->status !== Session::CANCELLED ? null : [
                'kind' => $session->cancel_kind, 'by_you' => $session->cancelled_by !== null && $session->cancelled_by === $viewer->id,
                'reason' => $session->cancel_kind === 'mentorship_ended' ? null : $session->cancel_reason, 'late' => $session->cancelled_late,
            ],
            'outcome_by_you' => $session->outcome_by === null ? null : $session->outcome_by === $viewer->id,
            'dispute_note' => $session->dispute_note,
            'your_response' => $response,
            'can' => Sessions::allowed($session, $mentorship, $viewer->id, $response),
        ];
    }

    /** One session for a participant; the link only for those who accepted (§4.4). @return array<string, mixed> */
    public function sessionDetail(Session $session, User $viewer): array
    {
        $mentorship = $session->mentorship_id ? Mentorship::with(['mentor', 'mentee'])->find($session->mentorship_id) : null;
        $participants = Participant::with('user:id,first_name,last_name')->where('session_id', $session->id)->where('response', '<>', 'removed')->get();
        $mine = $participants->firstWhere('user_id', $viewer->id);
        $seesLink = $mine !== null && $mine->response === 'accepted' && $session->isUpcoming();
        $taking = in_array($mine?->response, ['invited', 'accepted'], true);
        $notes = app(SessionNotes::class);
        // M7.7b (P11): in a programme session, people who have not met see only the organiser and the number
        // attending; other participants' names never reach them, also not as authors of agenda items or notes.
        $hideOthers = $session->kind === Session::PROGRAMME && $session->organiser_id !== $viewer->id;
        $name = fn (?string $authorId) => $authorId === null ? 'Deleted account'
            : ($hideOthers && $authorId !== $viewer->id && $authorId !== $session->organiser_id ? 'A participant'
                : ($participants->firstWhere('user_id', $authorId)?->user?->full_name ?? 'A participant'));
        $shown = $hideOthers ? $participants->filter(fn (Participant $p) => $p->user_id === $viewer->id || $p->role === Participant::ORGANISER) : $participants;

        return $this->session($session, $mentorship, $viewer, $mine?->response) + [
            // M7.5b: the agenda and shared notes (in a group, nothing from a participant the viewer has a block with).
            'agenda' => $notes->items($viewer, $session)->map(fn (AgendaItem $i) => [
                'id' => $i->id, 'text' => $i->text, 'done' => $i->done, 'yours' => $i->author_id === $viewer->id,
                'author' => $name($i->author_id),
            ])->values(),
            'shared_notes' => $notes->notes($viewer, $session)->map(fn (SharedNote $n) => [
                'id' => $n->id, 'body' => $n->body, 'yours' => $n->author_id === $viewer->id, 'version' => $n->version,
                'author' => $name($n->author_id),
                'locked' => $n->isLocked(), 'editable_until' => $n->editable_until->toIso8601ZuluString(), 'updated_at' => $n->updated_at->toIso8601ZuluString(),
            ])->values(),
            'tools' => array_values(array_filter([
                $taking && $session->isUpcoming() ? 'agenda' : null,
                $taking && ! $session->starts_at->isFuture() && $session->status !== Session::CANCELLED ? 'note' : null,
            ])),
            'objectives' => $session->objectives,
            'meeting_link' => $seesLink ? $session->meeting_link : null,
            'provider' => $session->meeting_link !== null ? $session->provider?->name : null,
            'organiser_is_you' => $session->organiser_id === $viewer->id,
            'participants' => $shown->map(fn (Participant $p) => [
                'name' => $p->user?->full_name ?? 'Deleted account', 'role' => $p->role, 'response' => $p->response, 'you' => $p->user_id === $viewer->id,
            ])->values(),
            // M7.8a (Q6): the viewer's reminder email for this session could not be sent.
            'reminder_failed' => MentorshipNoticeFailure::where('subject_id', $session->id)->where('user_id', $viewer->id)->exists(),
            'names_hidden' => $hideOthers,
            'attending' => $participants->where('response', 'accepted')->count(),
            'programme' => $session->programme_id === null ? null
                : ['id' => $session->programme_id, 'title' => MentorshipProgramme::whereKey($session->programme_id)->value('title')],
            'mentorship' => $mentorship === null ? null : [
                'id' => $mentorship->id, 'status' => $mentorship->status,
                'other' => ($mentorship->mentor_id === $viewer->id ? $mentorship->mentee : $mentorship->mentor)?->full_name ?? 'Deleted account',
                'role' => $mentorship->mentor_id === $viewer->id ? 'mentor' : 'mentee',
            ],
        ];
    }
}
