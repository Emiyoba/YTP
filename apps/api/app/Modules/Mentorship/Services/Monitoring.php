<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The staff monitoring screen (M7.9b, T14, D-202), for `mentorship.monitor`.
 *  - Counts: mentorships by state, flagged and nudged, overdue milestones, requests waiting over 3 days, early
 *    endings, check-in alerts, open reports, failed emails and low "respectful" feedback.
 *  - Lists: flagged individual mentorships and check-in alerts, with names, dates and states.
 *  - One mentorship's monitoring detail (audited): states, counts and dates, its check-in answers and the number
 *    of feedback answers.
 * Built from states, counts and timestamps only: every query names its columns, and none reads messages, notes,
 * agendas, reflections, module answers or feedback comments (a test reads the SQL).
 */
class Monitoring
{
    public const REQUEST_WAIT_DAYS = 3;

    public const EARLY_DAYS = 30;

    public function __construct(private readonly CheckIns $checkins, private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $states = DB::table('mentorships')->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status');
        $today = CarbonImmutable::now(Programmes::ZONE)->toDateString();
        $flagged = DB::table('mentorship_inactivity')->join('mentorships', 'mentorships.id', '=', 'mentorship_inactivity.mentorship_id')
            ->where('mentorship_inactivity.flagged_to', 'ytp')->whereNotNull('mentorship_inactivity.flagged_at')
            ->orderBy('mentorship_inactivity.flagged_at')->limit(200)
            ->get(['mentorships.id', 'mentorships.mentor_id', 'mentorships.mentee_id', 'mentorships.started_at', 'mentorship_inactivity.last_activity_at', 'mentorship_inactivity.flagged_at']);
        $names = $this->names($flagged->pluck('mentor_id')->merge($flagged->pluck('mentee_id'))->filter()->unique()->values()->all());

        return [
            'counts' => [
                'active' => (int) ($states['active'] ?? 0),
                'paused' => (int) ($states['paused'] ?? 0),
                'suspended' => (int) ($states['suspended'] ?? 0),
                'ended' => (int) (($states['completed'] ?? 0) + ($states['cancelled'] ?? 0) + ($states['terminated'] ?? 0)),
                'flagged' => DB::table('mentorship_inactivity')->whereNotNull('flagged_at')->count(),
                'nudged' => DB::table('mentorship_inactivity')->whereNotNull('nudged_at')->whereNull('flagged_at')->count(),
                'milestones_overdue' => DB::table('mentorship_milestones')->join('mentorships', 'mentorships.id', '=', 'mentorship_milestones.mentorship_id')
                    ->whereIn('mentorships.status', ['active', 'paused'])->whereIn('mentorship_milestones.status', ['planned', 'in_progress'])
                    ->whereNotNull('mentorship_milestones.due_on')->where('mentorship_milestones.due_on', '<', $today)->count(),
                'requests_waiting' => DB::table('mentorship_requests')->whereIn('status', ['pending', 'offered'])
                    ->where('created_at', '<', now()->subDays(self::REQUEST_WAIT_DAYS))->count(),
                'early_endings' => DB::table('mentorships')->whereIn('status', ['completed', 'cancelled', 'terminated'])
                    ->where('ended_at', '>=', now()->subDays(self::EARLY_DAYS))
                    ->whereRaw("ended_at < started_at + interval '".self::EARLY_DAYS." days'")->count(),
                'checkin_alerts' => DB::table('mentorship_checkins')->where('answer', 'not_well')->whereNull('followed_up_at')->count(),
                'open_reports' => DB::table('mentorship_reports')->where('status', 'open')->count(),
                'failed_emails' => DB::table('mentorship_notice_failures')->where('failed_at', '>=', now()->subDays(30))->count(),
                'low_respectful' => DB::table('mentorship_feedback')->where('respectful', '<=', 2)->where('created_at', '>=', now()->subDays(90))->count(),
            ],
            'flagged' => $flagged->map(fn ($r) => [
                'id' => $r->id, 'mentor' => $names[$r->mentor_id] ?? 'Deleted account', 'mentee' => $names[$r->mentee_id] ?? 'Deleted account',
                'started_at' => $this->iso($r->started_at), 'last_activity_at' => $this->iso($r->last_activity_at), 'flagged_at' => $this->iso($r->flagged_at),
            ])->values()->all(),
            'checkin_alerts' => $this->checkins->alerts(),
        ];
    }

    /** One mentorship's monitoring detail: states, counts and dates only. Audited. @return array<string, mixed> */
    public function detail(User $staff, string $mentorshipId): array
    {
        $m = DB::table('mentorships')->where('id', $mentorshipId)
            ->first(['id', 'mentor_id', 'mentee_id', 'programme_id', 'status', 'started_at', 'ended_at', 'end_reason']);
        abort_if($m === null, 404);
        $names = $this->names(array_values(array_filter([$m->mentor_id, $m->mentee_id])));
        $sessions = DB::table('mentorship_sessions')->where('mentorship_id', $m->id)->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status');
        $milestones = DB::table('mentorship_milestones')->where('mentorship_id', $m->id)->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status');
        $inactivity = DB::table('mentorship_inactivity')->where('mentorship_id', $m->id)->first(['last_activity_at', 'nudged_at', 'flagged_at', 'flagged_to']);
        $checkins = DB::table('mentorship_checkins')->where('mentorship_id', $m->id)->orderByDesc('due_at')->limit(50)
            ->get(['id', 'due_at', 'answer', 'comment', 'answered_at', 'closed_at', 'follow_up_note', 'followed_up_at']);
        $this->audit->record('mentorship.monitoring.viewed', $staff, null, metadata: ['mentorship_id' => $m->id]);

        return [
            'id' => $m->id, 'mentor' => $names[$m->mentor_id] ?? 'Deleted account', 'mentee' => $names[$m->mentee_id] ?? 'Deleted account',
            'programme' => $m->programme_id ? DB::table('mentorship_programmes')->where('id', $m->programme_id)->value('title') : null,
            'status' => $m->status, 'started_at' => $this->iso($m->started_at), 'ended_at' => $this->iso($m->ended_at), 'end_reason' => $m->end_reason,
            'sessions' => $sessions->map(fn ($n) => (int) $n)->all(),
            'milestones' => $milestones->map(fn ($n) => (int) $n)->all(),
            'last_activity_at' => $this->iso($inactivity?->last_activity_at), 'nudged_at' => $this->iso($inactivity?->nudged_at),
            'flagged_at' => $this->iso($inactivity?->flagged_at), 'flagged_to' => $inactivity?->flagged_to,
            'checkins' => $checkins->map(fn ($c) => [
                'id' => $c->id, 'due_at' => $this->iso($c->due_at),
                'state' => $c->answer ?? ($c->closed_at !== null ? 'closed' : 'open'), 'comment' => $c->comment,
                'answered_at' => $this->iso($c->answered_at), 'follow_up_note' => $c->follow_up_note, 'followed_up_at' => $this->iso($c->followed_up_at),
            ])->values()->all(),
            'feedback_answers' => DB::table('mentorship_feedback')->where('mentorship_id', $m->id)->count(),
        ];
    }

    /** @param list<string> $ids @return array<string, string> */
    private function names(array $ids): array
    {
        return DB::table('users')->whereIn('id', $ids)->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($u) => [$u->id => trim($u->first_name.' '.$u->last_name) ?: 'Deleted account'])->all();
    }

    private function iso(mixed $t): ?string
    {
        return $t === null ? null : CarbonImmutable::parse($t)->toIso8601ZuluString();
    }
}
