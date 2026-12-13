<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipInactivity as Row;
use App\Modules\Mentorship\Models\MentorshipSetting as Setting;
use App\Modules\Mentorship\Notifications\MentorshipNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Inactivity (M7.9b, T13, D-202). Activity is the latest of: the mentorship starting, resuming or being reinstated,
 * other mentorship events (agreements, action items added, materials and modules shared), a message, a session held
 * or booked, a milestone change, a shared note and an action item change. Only states and timestamps are read,
 * never text. Active mentorships only: paused and ended ones are left alone (their row is removed).
 *  - After `nudge_days` (21) without activity, both people get one friendly nudge.
 *  - After `flag_days` (45) the mentorship is flagged: to its programme's managers (on their dashboard) or, for an
 *    individual mentorship, to YTP staff (the monitoring screen).
 *  - New activity clears the nudge and the flag.
 */
class Inactivity
{
    /** Events that are not activity by either person. */
    private const NOT_ACTIVITY = ['paused', 'suspended', 'ended'];

    /** @return array{nudged: int, flagged: int, cleared: int} */
    public function run(): array
    {
        $nudgeDays = Setting::get('nudge_days');
        $flagDays = Setting::get('flag_days');
        // Rows of mentorships that are no longer active go.
        Row::whereHas('mentorship', fn ($q) => $q->where('status', '<>', Mentorship::ACTIVE))->delete();

        $counts = ['nudged' => 0, 'flagged' => 0, 'cleared' => 0];
        Mentorship::with('mentor:id,first_name,last_name,email', 'mentee:id,first_name,last_name,email')->where('status', Mentorship::ACTIVE)
            ->orderBy('id')->chunkById(500, function ($mentorships) use ($nudgeDays, $flagDays, &$counts) {
                $last = $this->lastActivity($mentorships->pluck('id')->all(), $mentorships->pluck('started_at', 'id')->all());
                $rows = Row::whereIn('mentorship_id', $mentorships->pluck('id'))->get()->keyBy('mentorship_id');
                foreach ($mentorships as $m) {
                    $at = $last[$m->id];
                    $row = $rows[$m->id] ?? new Row(['mentorship_id' => $m->id, 'last_activity_at' => $at]);
                    if ($row->exists && $at->gt($row->last_activity_at) && ($row->nudged_at !== null || $row->flagged_at !== null)) {
                        $row->forceFill(['nudged_at' => null, 'flagged_at' => null, 'flagged_to' => null, 'cleared_at' => now()]);
                        $counts['cleared']++;
                    }
                    $row->last_activity_at = $at;
                    $days = (int) floor($at->diffInDays(now(), true));
                    if ($days >= $nudgeDays && $row->nudged_at === null) {
                        $row->nudged_at = now();
                        $this->nudge($m, $days);
                        $counts['nudged']++;
                    }
                    if ($days >= $flagDays && $row->flagged_at === null) {
                        $row->forceFill(['flagged_at' => now(), 'flagged_to' => $m->programme_id !== null ? 'programme' : 'ytp']);
                        $counts['flagged']++;
                    }
                    $row->save();
                }
            });

        return $counts;
    }

    /**
     * The last activity of each mentorship, from timestamps only.
     *
     * @param  list<string>  $ids
     * @param  array<string, mixed>  $started
     * @return array<string, CarbonImmutable>
     */
    public function lastActivity(array $ids, array $started): array
    {
        $max = fn ($query, string $column) => $query->whereIn('mentorship_id', $ids)->select('mentorship_id', DB::raw("max({$column}) as last"))
            ->groupBy('mentorship_id')->pluck('last', 'mentorship_id');
        $sources = [
            $max(DB::table('mentorship_events')->whereNotIn('event', self::NOT_ACTIVITY), 'created_at'),
            $max(DB::table('mentorship_messages'), 'sent_at'),
            $max(DB::table('mentorship_sessions')->where('status', 'completed'), 'ends_at'),
            $max(DB::table('mentorship_sessions'), 'created_at'),
            $max(DB::table('mentorship_action_items'), 'updated_at'),
            DB::table('mentorship_milestone_events')->join('mentorship_milestones', 'mentorship_milestones.id', '=', 'mentorship_milestone_events.milestone_id')
                ->whereIn('mentorship_milestones.mentorship_id', $ids)->select('mentorship_milestones.mentorship_id', DB::raw('max(mentorship_milestone_events.created_at) as last'))
                ->groupBy('mentorship_milestones.mentorship_id')->pluck('last', 'mentorship_id'),
            DB::table('mentorship_shared_notes')->join('mentorship_sessions', 'mentorship_sessions.id', '=', 'mentorship_shared_notes.session_id')
                ->whereIn('mentorship_sessions.mentorship_id', $ids)->select('mentorship_sessions.mentorship_id', DB::raw('max(mentorship_shared_notes.updated_at) as last'))
                ->groupBy('mentorship_sessions.mentorship_id')->pluck('last', 'mentorship_id'),
        ];
        $out = [];
        foreach ($ids as $id) {
            $times = collect($sources)->map(fn ($s) => $s[$id] ?? null)->push($started[$id] ?? null)->filter()
                ->map(fn ($t) => CarbonImmutable::parse($t))->filter(fn (CarbonImmutable $t) => ! $t->isFuture());
            $out[$id] = $times->max() ?? CarbonImmutable::now();
        }

        return $out;
    }

    private function nudge(Mentorship $m, int $days): void
    {
        foreach ([$m->mentor, $m->mentee] as $person) {
            if (! $person instanceof User) {
                continue;
            }
            $person->notify(MentorshipNotice::make('mentorship_quiet', 'Your mentorship has been quiet', [
                "Nothing has happened in your mentorship for {$days} days. A short message or a session can keep it going; if you need a break, you can pause it.",
            ], "/app/mentorship/m/{$m->id}", 'quiet:'.$m->id.':'.now()->toDateString()));
        }
    }
}
