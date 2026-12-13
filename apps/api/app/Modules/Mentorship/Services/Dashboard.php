<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipActionItem as Action;
use App\Modules\Mentorship\Models\MentorshipAgendaItem as Agenda;
use App\Modules\Mentorship\Models\MentorshipGoal as Goal;
use App\Modules\Mentorship\Models\MentorshipMaterialShare as Share;
use App\Modules\Mentorship\Models\MentorshipMilestone as Milestone;
use App\Modules\Mentorship\Models\MentorshipRequest as Req;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant as Participant;
use Illuminate\Support\Collection;

/**
 * M7.10 (D-205): the mentor's and the mentee's dashboard, across every open mentorship the person is in.
 * It shows the person's own shared work (M7_PLAN §4.16, §4.17 first row): sessions held and missed, milestones
 * and the progress per goal, action items, upcoming sessions with their agenda counts, and newly shared
 * materials. It never reads private notes, reflections, messages, feedback or check-ins.
 */
class Dashboard
{
    /** Upcoming sessions shown: the next 14 days, at most 10. */
    public const UPCOMING_DAYS = 14;

    public const UPCOMING_MAX = 10;

    /** Open action items listed (the total is always given). */
    public const ACTIONS_MAX = 20;

    /** Milestones listed as waiting or overdue. */
    public const MILESTONES_MAX = 20;

    /** Newly shared materials: the last 30 days, at most 5 (mentee only). */
    public const MATERIAL_DAYS = 30;

    public const MATERIALS_MAX = 5;

    private const NOT_DONE = [Milestone::PLANNED, Milestone::IN_PROGRESS, Milestone::MARKED_DONE];

    public function __construct(private readonly Inactivity $inactivity) {}

    /** @return array<string, mixed> */
    public function for(User $user, string $as): array
    {
        $mine = $as === 'mentor' ? 'mentor_id' : 'mentee_id';
        $mentorships = Mentorship::with(['mentor:id,first_name,last_name', 'mentee:id,first_name,last_name', 'programme:id,title'])
            ->where($mine, $user->id)->whereIn('status', Mentorship::OPEN)->orderBy('started_at')->limit(100)->get();
        $ids = $mentorships->pluck('id')->all();
        $other = $mentorships->mapWithKeys(fn (Mentorship $m) => [$m->id => ($as === 'mentor' ? $m->mentee : $m->mentor)?->full_name ?? 'Deleted account']);
        $today = now('Africa/Lusaka')->toDateString();

        $milestones = Milestone::whereIn('mentorship_id', $ids)->where('status', '<>', Milestone::SUGGESTED)->get();
        $goals = Goal::whereIn('mentorship_id', $ids)->where('status', Goal::ACTIVE)->orderBy('position')->orderBy('created_at')->get()->groupBy('mentorship_id');
        $actions = Action::whereIn('mentorship_id', $ids)->whereNull('done_at')->get();
        $sessions = Session::whereIn('mentorship_id', $ids)->where('kind', Session::ONE_TO_ONE)
            ->whereIn('status', [Session::COMPLETED, Session::MISSED])->selectRaw('mentorship_id, status, count(*) as n')
            ->groupBy('mentorship_id', 'status')->get()->groupBy('mentorship_id');
        $last = $ids === [] ? [] : $this->inactivity->lastActivity($ids, $mentorships->pluck('started_at', 'id')->all());

        $overdue = fn (Milestone $m) => in_array($m->status, self::NOT_DONE, true) && $m->due_on !== null && $m->due_on->toDateString() < $today;
        $relationships = $mentorships->map(function (Mentorship $m) use ($milestones, $goals, $actions, $sessions, $last, $other, $overdue, $today) {
            $ms = $milestones->where('mentorship_id', $m->id)->where('status', '<>', Milestone::DROPPED);
            $acts = $actions->where('mentorship_id', $m->id);
            $held = $sessions->get($m->id, collect());

            return [
                'id' => $m->id,
                'other' => $other[$m->id],
                'status' => $m->status,
                'programme' => $m->programme?->title,
                'sessions_held' => (int) ($held->firstWhere('status', Session::COMPLETED)?->n ?? 0),
                'sessions_missed' => (int) ($held->firstWhere('status', Session::MISSED)?->n ?? 0),
                'milestones' => [
                    'achieved' => $ms->where('status', Milestone::ACHIEVED)->count(),
                    'total' => $ms->count(),
                    'waiting' => $ms->where('status', Milestone::MARKED_DONE)->count(),
                    'overdue' => $ms->filter($overdue)->count(),
                ],
                'goals' => $goals->get($m->id, collect())->map(fn (Goal $g) => [
                    'id' => $g->id,
                    'title' => $g->title,
                    'achieved' => $ms->where('goal_id', $g->id)->where('status', Milestone::ACHIEVED)->count(),
                    'total' => $ms->where('goal_id', $g->id)->count(),
                ])->values(),
                'actions' => ['open' => $acts->count(), 'overdue' => $acts->filter(fn (Action $a) => $a->due_on !== null && $a->due_on->toDateString() < $today)->count()],
                'last_activity_at' => isset($last[$m->id]) ? $last[$m->id]->toIso8601ZuluString() : null,
            ];
        })->values();

        $data = [
            'as' => $as,
            'relationships' => $relationships,
            'milestones_waiting' => $this->waiting($milestones, $mentorships, $as, $other),
            'milestones_overdue' => $milestones->filter($overdue)->sortBy('due_on')->take(self::MILESTONES_MAX)
                ->map(fn (Milestone $m) => $this->milestone($m, $other))->values(),
            'actions' => $this->actions($actions, $as, $other, $today),
            'upcoming' => $this->upcoming($user, $ids, $other),
        ];
        if ($as === 'mentor') {
            $data['requests_waiting'] = Req::where(fn ($q) => $q->where(fn ($q) => $q->where('mentor_id', $user->id)->where('status', Req::PENDING))
                ->orWhere(fn ($q) => $q->where('offered_mentor_id', $user->id)->where('status', Req::OFFERED)))->count();
        } else {
            $data['materials'] = $this->materials($ids, $other);
        }

        return $data;
    }

    /**
     * What waits for the viewer: for the mentee, milestones the mentor marked done (to confirm or return,
     * H23); for the mentor, milestones the mentee achieved that the mentor has not acknowledged yet.
     *
     * @param  Collection<int, Milestone>  $milestones
     * @param  Collection<int, Mentorship>  $mentorships
     * @param  Collection<string, string>  $other
     * @return list<array<string, mixed>>
     */
    private function waiting(Collection $milestones, Collection $mentorships, string $as, Collection $other): array
    {
        $byId = $mentorships->keyBy('id');
        $rows = $as === 'mentee'
            ? $milestones->filter(fn (Milestone $m) => $m->status === Milestone::MARKED_DONE && $m->marked_done_by === $byId[$m->mentorship_id]->mentor_id)
            : $milestones->filter(fn (Milestone $m) => $m->status === Milestone::ACHIEVED && $m->acknowledged_at === null
                && $m->marked_done_by === $byId[$m->mentorship_id]->mentee_id);

        return $rows->sortBy('marked_done_at')->take(self::MILESTONES_MAX)->map(fn (Milestone $m) => $this->milestone($m, $other))->values()->all();
    }

    /** @param Collection<string, string> $other @return array<string, mixed> */
    private function milestone(Milestone $m, Collection $other): array
    {
        return [
            'id' => $m->id,
            'mentorship_id' => $m->mentorship_id,
            'other' => $other[$m->mentorship_id],
            'title' => $m->title,
            'status' => $m->status,
            'due_on' => $m->due_on?->toDateString(),
            'marked_done_at' => $m->marked_done_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * The viewer's own open action items, overdue first, then by due date (none last).
     *
     * @param  Collection<int, Action>  $actions
     * @param  Collection<string, string>  $other
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    private function actions(Collection $actions, string $as, Collection $other, string $today): array
    {
        $own = $actions->where('owner', $as);

        return [
            'total' => $own->count(),
            'items' => $own->sortBy(fn (Action $a) => ($a->due_on?->toDateString() ?? '9999-12-31').$a->created_at->toIso8601ZuluString())
                ->take(self::ACTIONS_MAX)->map(fn (Action $a) => [
                    'id' => $a->id,
                    'mentorship_id' => $a->mentorship_id,
                    'other' => $other[$a->mentorship_id],
                    'title' => $a->title,
                    'due_on' => $a->due_on?->toDateString(),
                    'overdue' => $a->due_on !== null && $a->due_on->toDateString() < $today,
                ])->values()->all(),
        ];
    }

    /**
     * Sessions in the next 14 days: one-to-one sessions of the viewer's open mentorships, and group and
     * programme sessions the viewer takes part in (not removed or declined).
     *
     * @param  list<string>  $ids
     * @param  Collection<string, string>  $other
     * @return list<array<string, mixed>>
     */
    private function upcoming(User $user, array $ids, Collection $other): array
    {
        $sessions = Session::whereIn('status', Session::UPCOMING)->where('starts_at', '>', now())->where('starts_at', '<=', now()->addDays(self::UPCOMING_DAYS))
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('kind', Session::ONE_TO_ONE)->whereIn('mentorship_id', $ids))
                ->orWhere(fn ($q) => $q->whereIn('kind', Session::MANY)
                    ->whereIn('id', Participant::where('user_id', $user->id)->whereNotIn('response', ['removed', 'declined'])->select('session_id'))))
            ->orderBy('starts_at')->limit(self::UPCOMING_MAX)->get();
        $agenda = Agenda::whereIn('session_id', $sessions->pluck('id'))->selectRaw('session_id, count(*) as n, count(*) filter (where author_id = ?) as mine', [$user->id])
            ->groupBy('session_id')->get()->keyBy('session_id');

        return $sessions->map(fn (Session $s) => [
            'id' => $s->id,
            'title' => $s->title,
            'kind' => $s->kind,
            'status' => $s->status,
            'starts_at' => $s->starts_at->toIso8601ZuluString(),
            'duration_minutes' => $s->duration_minutes,
            'mentorship_id' => $s->kind === Session::ONE_TO_ONE ? $s->mentorship_id : null,
            'other' => $s->kind === Session::ONE_TO_ONE ? ($other[$s->mentorship_id] ?? null) : null,
            'agenda_items' => (int) ($agenda[$s->id]->n ?? 0),
            'my_agenda_items' => (int) ($agenda[$s->id]->mine ?? 0),
        ])->values()->all();
    }

    /**
     * Materials shared into the mentee's open mentorships in the last 30 days and still available.
     *
     * @param  list<string>  $ids
     * @param  Collection<string, string>  $other
     * @return list<array<string, mixed>>
     */
    private function materials(array $ids, Collection $other): array
    {
        return Share::with('material:id,title,kind,hidden_at')->whereIn('mentorship_id', $ids)->whereNull('withdrawn_at')
            ->where('shared_at', '>=', now()->subDays(self::MATERIAL_DAYS))->orderByDesc('shared_at')->limit(50)->get()
            ->filter(fn (Share $s) => $s->material !== null && ! $s->material->isHidden())->take(self::MATERIALS_MAX)
            ->map(fn (Share $s) => [
                'id' => $s->id,
                'mentorship_id' => $s->mentorship_id,
                'other' => $other[$s->mentorship_id],
                'title' => $s->material->title,
                'kind' => $s->material->kind,
                'shared_at' => $s->shared_at->toIso8601ZuluString(),
            ])->values()->all();
    }
}
