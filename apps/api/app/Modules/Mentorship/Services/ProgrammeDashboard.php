<?php

namespace App\Modules\Mentorship\Services;

use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MentorshipProgramme as Programme;
use App\Modules\Mentorship\Models\MentorshipProgrammeManager as Manager;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\OrganisationMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The organisation's programme dashboard (M7.7b, P14, M7_7_PLAN §4.3, D-179).
 *  - A programme's managers see its counts and, per programme mentorship, the mentor and mentee names, the
 *    state, sessions held and missed, milestones achieved, overdue or awaiting confirmation, modules completed
 *    and the days since the last activity ("quiet" after 21 days, H24).
 *  - Reporting officers and mentorship administrators see totals for all the organisation's programmes, with no
 *    names.
 * Built from states, counts and timestamps only: every query names its columns, and none reads private or
 * shared notes, agendas, reflections, messages, module answers or feedback (M7_PLAN §11 item 15; a test reads
 * the SQL). Every opening is audited (`mentorship.programme.dashboard_viewed`).
 */
class ProgrammeDashboard
{
    public const QUIET_DAYS = 21;

    public function __construct(
        private readonly Programmes $programmes,
        private readonly OrganisationMentorship $organisations,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The organisation view: the programmes the member manages, with counts; and, for reporting officers and
     * administrators, totals over all programmes without names.
     *
     * @return array{managed: list<array<string, mixed>>, totals: ?array<string, int>}
     */
    public function organisation(OrganisationMember $member): array
    {
        $reports = $this->organisations->has($member, Key::REPORTING) || $this->organisations->has($member, Key::ADMIN);
        $manages = $this->organisations->has($member, Key::PROGRAMME_MANAGER);
        abort_unless($reports || $manages, 403, 'You need the "Programme manager" or "Reporting" mentorship permission in this organisation.');
        $managed = $manages
            ? Programme::where('organisation_id', $member->organisation_id)->whereIn('id', Manager::where('organisation_member_id', $member->id)->select('programme_id'))
                ->orderByDesc('created_at')->limit(50)->get(['id', 'title', 'status', 'places'])
            : collect();
        $rows = $managed->map(fn (Programme $p) => ['id' => $p->id, 'title' => $p->title, 'status' => $p->status, 'places' => $p->places]
            + $this->totals($this->metrics([$p->id]), [$p->id]))->values()->all();
        $totals = null;
        if ($reports) {
            $ids = Programme::where('organisation_id', $member->organisation_id)->pluck('id')->all();
            $totals = ['programmes' => count($ids), 'programmes_running' => Programme::where('organisation_id', $member->organisation_id)
                ->whereIn('status', [Programme::PUBLISHED, Programme::OPEN, Programme::CLOSED, Programme::ACTIVE])->count()] + $this->totals($this->metrics($ids), $ids);
        }
        $this->audit->record('mentorship.programme.dashboard_viewed', $member->user, null, metadata: [
            'organisation_id' => $member->organisation_id, 'programme_id' => null, 'with_names' => false,
        ]);

        return ['managed' => $rows, 'totals' => $totals];
    }

    /** One programme for its managers: counts and per-mentorship rows with names. @return array<string, mixed> */
    public function programme(OrganisationMember $member, string $programmeId): array
    {
        $programme = $this->programmes->managed($member, $programmeId, false);
        $rows = $this->metrics([$programme->id]);
        $names = DB::table('users')->whereIn('id', $rows->pluck('mentor_id')->merge($rows->pluck('mentee_id'))->filter()->unique()->values())
            ->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $name = fn (?string $id) => $id === null ? 'Deleted account' : (trim(($names[$id]->first_name ?? '').' '.($names[$id]->last_name ?? '')) ?: 'Deleted account');
        $this->audit->record('mentorship.programme.dashboard_viewed', $member->user, null, metadata: [
            'organisation_id' => $member->organisation_id, 'programme_id' => $programme->id, 'with_names' => true,
        ]);

        return ['programme' => ['id' => $programme->id, 'title' => $programme->title, 'status' => $programme->status, 'places' => $programme->places],
            'quiet_days' => self::QUIET_DAYS]
            + $this->totals($rows, [$programme->id])
            + ['mentorships' => $rows->map(fn (array $r) => ['mentor' => $name($r['mentor_id']), 'mentee' => $name($r['mentee_id'])]
                + array_diff_key($r, array_flip(['mentor_id', 'mentee_id', 'programme_id'])))->values()->all()];
    }

    /**
     * Counts for a set of programmes.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  list<string>  $ids
     * @return array<string, int>
     */
    private function totals(Collection $rows, array $ids): array
    {
        $members = DB::table('mentorship_programme_members')->whereIn('programme_id', $ids)->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status');

        return [
            'applications_waiting' => DB::table('mentorship_programme_applications')->whereIn('programme_id', $ids)->where('status', 'submitted')->count(),
            'participants' => (int) (($members['waiting_for_mentor'] ?? 0) + ($members['offered'] ?? 0) + ($members['matched'] ?? 0)),
            'waiting_for_mentor' => (int) (($members['waiting_for_mentor'] ?? 0) + ($members['offered'] ?? 0)),
            'participants_completed' => (int) ($members['completed'] ?? 0),
            'mentorships_active' => $rows->where('status', 'active')->count(),
            'mentorships_paused' => $rows->where('status', 'paused')->count(),
            'mentorships_completed' => $rows->where('status', 'completed')->count(),
            'mentorships_quiet' => $rows->where('quiet', true)->count(),
            'mentorships_flagged' => $rows->where('flagged', true)->count(),
            'sessions_held' => (int) $rows->sum('sessions_held'),
            'sessions_missed' => (int) $rows->sum('sessions_missed'),
            'milestones_achieved' => (int) $rows->sum('milestones_achieved'),
            'milestones_overdue' => (int) $rows->sum('milestones_overdue'),
            'milestones_awaiting_confirmation' => (int) $rows->sum('milestones_awaiting_confirmation'),
            'modules_completed' => (int) $rows->sum('modules_completed'),
        ];
    }

    /**
     * One row per programme mentorship, from states, counts and timestamps only.
     *
     * @param  list<string>  $programmeIds
     * @return Collection<int, array<string, mixed>>
     */
    private function metrics(array $programmeIds): Collection
    {
        $mentorships = DB::table('mentorships')->whereIn('programme_id', $programmeIds)->orderByDesc('started_at')->limit(2000)
            ->get(['id', 'programme_id', 'mentor_id', 'mentee_id', 'status', 'started_at', 'ended_at']);
        if ($mentorships->isEmpty()) {
            return collect();
        }
        $ids = $mentorships->pluck('id')->all();
        $today = CarbonImmutable::now(Programmes::ZONE)->toDateString();

        $sessions = DB::table('mentorship_sessions')->whereIn('mentorship_id', $ids)->whereIn('status', ['completed', 'missed'])
            ->select('mentorship_id', 'status', DB::raw('count(*) as n'), DB::raw('max(ends_at) as last'))->groupBy('mentorship_id', 'status')->get();
        $milestones = DB::table('mentorship_milestones')->whereIn('mentorship_id', $ids)->get(['mentorship_id', 'status', 'due_on']);
        $milestoneEvents = DB::table('mentorship_milestone_events')->join('mentorship_milestones', 'mentorship_milestones.id', '=', 'mentorship_milestone_events.milestone_id')
            ->whereIn('mentorship_milestones.mentorship_id', $ids)->select('mentorship_milestones.mentorship_id', DB::raw('max(mentorship_milestone_events.created_at) as last'))
            ->groupBy('mentorship_milestones.mentorship_id')->pluck('last', 'mentorship_id');
        $events = DB::table('mentorship_events')->whereIn('mentorship_id', $ids)->select('mentorship_id', DB::raw('max(created_at) as last'))
            ->groupBy('mentorship_id')->pluck('last', 'mentorship_id');
        // M7.8b (Q12): a message counts as activity. Only the mentorship and the time are read, never the text.
        $messages = DB::table('mentorship_messages')->whereIn('mentorship_id', $ids)->select('mentorship_id', DB::raw('max(sent_at) as last'))
            ->groupBy('mentorship_id')->pluck('last', 'mentorship_id');
        // M7.9b (T13): mentorships flagged after 45 quiet days (a setting) by the daily monitoring round.
        $flagged = DB::table('mentorship_inactivity')->whereIn('mentorship_id', $ids)->whereNotNull('flagged_at')->pluck('mentorship_id')->flip();

        // Modules completed: every current required item done. Only ids and done times are read, never answers.
        $assignments = DB::table('mentorship_module_assignments')->whereIn('mentorship_id', $ids)->get(['id', 'mentorship_id', 'module_id']);
        $required = DB::table('mentorship_module_items')->whereIn('module_id', $assignments->pluck('module_id')->unique()->values())->where('required', true)
            ->whereNull('archived_at')->get(['id', 'module_id'])->groupBy('module_id');
        $done = DB::table('mentorship_module_item_progress')->whereIn('assignment_id', $assignments->pluck('id'))->whereNotNull('done_at')
            ->get(['assignment_id', 'item_id'])->groupBy('assignment_id');
        $completedModules = $assignments->filter(function ($a) use ($required, $done) {
            $need = collect($required->get($a->module_id, []))->pluck('id');

            return $need->isNotEmpty() && $need->diff(collect($done->get($a->id, []))->pluck('item_id'))->isEmpty();
        })->countBy('mentorship_id');

        return $mentorships->map(function ($m) use ($sessions, $milestones, $milestoneEvents, $events, $messages, $completedModules, $today, $flagged) {
            $mine = $sessions->where('mentorship_id', $m->id);
            $stones = $milestones->where('mentorship_id', $m->id);
            $last = collect([$m->started_at, $events[$m->id] ?? null, $milestoneEvents[$m->id] ?? null, $messages[$m->id] ?? null, $mine->max('last')])
                ->filter()->map(fn ($t) => CarbonImmutable::parse($t))->filter(fn (CarbonImmutable $t) => $t->isPast())->max();
            $days = $last === null ? null : (int) floor($last->diffInDays(now(), true));
            $open = in_array($m->status, ['active', 'paused'], true);

            return [
                'programme_id' => $m->programme_id, 'mentor_id' => $m->mentor_id, 'mentee_id' => $m->mentee_id, 'status' => $m->status,
                'started_at' => CarbonImmutable::parse($m->started_at)->toIso8601ZuluString(),
                'ended_at' => $m->ended_at ? CarbonImmutable::parse($m->ended_at)->toIso8601ZuluString() : null,
                'sessions_held' => (int) ($mine->firstWhere('status', 'completed')->n ?? 0),
                'sessions_missed' => (int) ($mine->firstWhere('status', 'missed')->n ?? 0),
                'milestones_achieved' => $stones->where('status', 'achieved')->count(),
                'milestones_overdue' => $stones->whereIn('status', ['planned', 'in_progress'])->filter(fn ($s) => $s->due_on !== null && $s->due_on < $today)->count(),
                'milestones_awaiting_confirmation' => $stones->where('status', 'marked_done')->count(),
                'modules_completed' => (int) ($completedModules[$m->id] ?? 0),
                'days_since_activity' => $open ? $days : null,
                'quiet' => $open && $days !== null && $days >= self::QUIET_DAYS,
                'flagged' => $m->status === 'active' && isset($flagged[$m->id]),
            ];
        })->values();
    }
}
