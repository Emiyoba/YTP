<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMilestone as Milestone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Milestones (M7_PLAN §4.16, M7.5a §4.3, H23, D-161). The mentor creates them; the mentee may suggest one.
 * A milestone is achieved only when the mentee confirms it: when the mentor marks it done the mentee
 * confirms or returns it; when the mentee marks it done that is their confirmation. Each move runs under a
 * row lock and writes history; nothing is deleted.
 */
class Milestones
{
    public const ACTIONS = ['accept-suggestion', 'start', 'mark-done', 'confirm', 'return', 'acknowledge', 'drop'];

    public function __construct(private readonly MentorshipWork $work, private readonly WorkNotices $notices) {}

    /** @param array{title: string, done_means?: ?string, due_on?: ?string} $data */
    public function create(User $user, string $goalId, array $data): Milestone
    {
        return DB::transaction(function () use ($user, $goalId, $data) {
            $goal = MentorshipGoal::whereKey($goalId)->lockForUpdate()->first();
            abort_if($goal === null, 404);
            $mentorship = $this->work->openMentorship($user, $goal->mentorship_id, true);
            if ($goal->status !== MentorshipGoal::ACTIVE) {
                throw ValidationException::withMessages(['goal' => 'This goal has been dropped.']);
            }
            $count = Milestone::where('goal_id', $goal->id)->where('status', '<>', Milestone::DROPPED)->count();
            if ($count >= Milestone::MAX_PER_GOAL) {
                throw ValidationException::withMessages(['goal' => 'A goal can have at most '.Milestone::MAX_PER_GOAL.' milestones.']);
            }
            $isMentor = $this->work->isMentor($mentorship, $user);
            $milestone = Milestone::create([
                'mentorship_id' => $mentorship->id, 'goal_id' => $goal->id, 'title' => trim($data['title']),
                'done_means' => isset($data['done_means']) ? trim((string) $data['done_means']) ?: null : null, 'due_on' => $data['due_on'] ?? null,
                'status' => $isMentor ? Milestone::PLANNED : Milestone::SUGGESTED, 'created_by' => $user->id, 'position' => $count,
            ]);
            $this->work->milestoneEvent($milestone, $user, $isMentor ? 'created' : 'suggested', null);

            return $milestone;
        });
    }

    public function act(User $user, string $milestoneId, string $action, ?string $comment): Milestone
    {
        $after = null;
        $milestone = DB::transaction(function () use ($user, $milestoneId, $action, $comment, &$after) {
            $milestone = Milestone::whereKey($milestoneId)->lockForUpdate()->first();
            abort_if($milestone === null, 404);
            $mentorship = $this->work->openMentorship($user, $milestone->mentorship_id, true);
            $isMentor = $this->work->isMentor($mentorship, $user);
            $from = $milestone->status;
            $refuse = fn (string $why) => throw ValidationException::withMessages(['milestone' => $why]);

            switch ($action) {
                case 'accept-suggestion':
                    ($isMentor && $from === Milestone::SUGGESTED) || $refuse('Only the mentor can accept a suggested milestone.');
                    $milestone->status = Milestone::PLANNED;
                    break;
                case 'start':
                    ($isMentor && $from === Milestone::PLANNED) || $refuse('Only a planned milestone can be started, by the mentor.');
                    $milestone->status = Milestone::IN_PROGRESS;
                    break;
                case 'mark-done':
                    in_array($from, [Milestone::PLANNED, Milestone::IN_PROGRESS], true) || $refuse('This milestone cannot be marked done now.');
                    $milestone->forceFill(['marked_done_by' => $user->id, 'marked_done_at' => now(), 'done_note' => $comment]);
                    if ($isMentor) {
                        $milestone->status = Milestone::MARKED_DONE;
                        $after = 'waiting';
                    } else {
                        // The mentee's own marking is their confirmation (H23).
                        $milestone->forceFill(['status' => Milestone::ACHIEVED, 'confirmed_by' => $user->id, 'confirmed_at' => now()]);
                        $after = 'achieved_by_mentee';
                    }
                    break;
                case 'confirm':
                    (! $isMentor && $from === Milestone::MARKED_DONE) || $refuse('Only the mentee can confirm a milestone the mentor marked done.');
                    $milestone->forceFill(['status' => Milestone::ACHIEVED, 'confirmed_by' => $user->id, 'confirmed_at' => now()]);
                    break;
                case 'return':
                    (! $isMentor && $from === Milestone::MARKED_DONE) || $refuse('Only the mentee can return a milestone the mentor marked done.');
                    ($comment !== null && $comment !== '') || throw ValidationException::withMessages(['comment' => 'Say what is still missing.']);
                    $milestone->forceFill(['status' => Milestone::IN_PROGRESS, 'marked_done_by' => null, 'marked_done_at' => null, 'done_note' => null]);
                    break;
                case 'acknowledge':
                    ($isMentor && $from === Milestone::ACHIEVED && $milestone->marked_done_by === $mentorship->mentee_id && $milestone->acknowledged_at === null)
                        || $refuse('There is nothing to acknowledge.');
                    $milestone->acknowledged_at = now();
                    break;
                case 'drop':
                    in_array($from, [Milestone::SUGGESTED, Milestone::PLANNED, Milestone::IN_PROGRESS], true) || $refuse('This milestone cannot be dropped now.');
                    ($comment !== null && $comment !== '') || throw ValidationException::withMessages(['comment' => 'Give a reason for dropping it.']);
                    $milestone->forceFill(['status' => Milestone::DROPPED, 'drop_reason' => $comment]);
                    break;
                default:
                    abort(404);
            }
            $milestone->save();
            $this->work->milestoneEvent($milestone, $user, str_replace('-', '_', $action), $from, $comment);

            return $milestone;
        });

        if ($after !== null) {
            $mentorship = Mentorship::with(['mentor', 'mentee'])->find($milestone->mentorship_id);
            if ($mentorship?->mentor !== null && $mentorship->mentee !== null) {
                $after === 'waiting'
                    ? $this->notices->milestoneWaiting($mentorship, $milestone, $mentorship->mentor, $mentorship->mentee)
                    : $this->notices->milestoneAchievedByMentee($mentorship, $milestone, $mentorship->mentee, $mentorship->mentor);
            }
        }

        return $milestone;
    }

    /** What the viewer may do with a milestone now. @return list<string> */
    public static function allowed(Milestone $milestone, Mentorship $mentorship, string $viewerId): array
    {
        if (! $mentorship->isOpen()) {
            return [];
        }
        $isMentor = $mentorship->mentor_id === $viewerId;
        $s = $milestone->status;

        return array_values(array_filter([
            $isMentor && $s === Milestone::SUGGESTED ? 'accept-suggestion' : null,
            $isMentor && $s === Milestone::PLANNED ? 'start' : null,
            in_array($s, [Milestone::PLANNED, Milestone::IN_PROGRESS], true) ? 'mark-done' : null,
            ! $isMentor && $s === Milestone::MARKED_DONE ? 'confirm' : null,
            ! $isMentor && $s === Milestone::MARKED_DONE ? 'return' : null,
            $isMentor && $s === Milestone::ACHIEVED && $milestone->marked_done_by === $mentorship->mentee_id && $milestone->acknowledged_at === null ? 'acknowledge' : null,
            in_array($s, [Milestone::SUGGESTED, Milestone::PLANNED, Milestone::IN_PROGRESS], true) ? 'drop' : null,
        ]));
    }
}
