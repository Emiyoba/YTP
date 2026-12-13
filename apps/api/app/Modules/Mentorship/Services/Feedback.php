<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipFeedback as Answer;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Private feedback (M7.9b, T10, T11, D-202).
 *  - After a completed one-to-one session of a mentorship, each side may answer once, within 14 days.
 *  - When a mentorship ends (completed or cancelled), each side may answer once, within 30 days, adding
 *    "objectives met".
 *  - The person written about never reads answers or comments. A mentor sees a summary (rounded averages, no
 *    comments) only after 5 answers from at least 3 different mentees.
 *  - Low "respectful" answers from at least 2 different people within 90 days open one automatic report (T11);
 *    one answer never restricts anyone.
 */
class Feedback
{
    public function __construct(
        private readonly MentorshipWork $work,
        private readonly Reports $reports,
        private readonly AuditLogger $audit,
    ) {}

    /** What feedback the person can still give in one mentorship. @return array{sessions: list<array<string, mixed>>, end: bool} */
    public function pending(User $user, string $mentorshipId): array
    {
        $m = $this->work->mentorship($user, $mentorshipId);
        $given = Answer::where('mentorship_id', $m->id)->where('author_id', $user->id)->get(['kind', 'session_id']);
        $sessions = Session::where('mentorship_id', $m->id)->where('kind', Session::ONE_TO_ONE)->where('status', Session::COMPLETED)
            ->where('ends_at', '>=', now()->subDays(Answer::SESSION_DAYS))->whereNotIn('id', $given->pluck('session_id')->filter()->values())
            ->orderByDesc('starts_at')->limit(10)->get(['id', 'title', 'starts_at']);

        return [
            'sessions' => $sessions->map(fn (Session $s) => ['id' => $s->id, 'title' => $s->title, 'starts_at' => $s->starts_at->toIso8601ZuluString()])->values()->all(),
            'end' => $this->endOpen($m) && ! $given->contains('kind', 'end'),
        ];
    }

    /** @param array<string, mixed> $data */
    public function forSession(User $user, string $sessionId, array $data): Answer
    {
        $session = Session::whereKey($sessionId)->where('kind', Session::ONE_TO_ONE)->first();
        abort_if($session === null || $session->mentorship_id === null, 404);
        $m = $this->work->mentorship($user, $session->mentorship_id);
        if ($session->status !== Session::COMPLETED || $session->ends_at->lt(now()->subDays(Answer::SESSION_DAYS))) {
            throw ValidationException::withMessages(['session' => 'Feedback can be given within '.Answer::SESSION_DAYS.' days of a completed session.']);
        }

        return $this->save($user, $m, 'session', $session->id, $data);
    }

    /** @param array<string, mixed> $data */
    public function forEnd(User $user, string $mentorshipId, array $data): Answer
    {
        $m = $this->work->mentorship($user, $mentorshipId);
        if (! $this->endOpen($m)) {
            throw ValidationException::withMessages(['mentorship' => 'Feedback on the whole mentorship can be given within '.Answer::END_DAYS.' days of it ending.']);
        }

        return $this->save($user, $m, 'end', null, $data);
    }

    /**
     * A mentor's own summary: only with enough answers from enough mentees (T10). Never comments.
     *
     * @return array<string, mixed>
     */
    public function summaryFor(User $mentor): array
    {
        $rows = Answer::where('about_id', $mentor->id)->where('author_role', 'mentee')->get(array_merge(Answer::SCORES, ['author_id']));
        $people = $rows->pluck('author_id')->filter()->unique()->count();
        $enough = $rows->count() >= Answer::SUMMARY_ANSWERS && $people >= Answer::SUMMARY_PEOPLE;

        return [
            'shown' => $enough,
            'needs' => ['answers' => Answer::SUMMARY_ANSWERS, 'people' => Answer::SUMMARY_PEOPLE],
            'answers' => $enough ? $rows->count() : null,
            'averages' => $enough ? collect(Answer::SCORES)->mapWithKeys(fn (string $k) => [$k => round((float) $rows->avg($k), 1)])->all() : null,
        ];
    }

    /** The person's own answers, for their data download (T16). @return list<array<string, mixed>> */
    public function givenBy(User $user): array
    {
        return Answer::where('author_id', $user->id)->orderByDesc('created_at')->limit(1000)->get()
            ->map(fn (Answer $a) => ['kind' => $a->kind, 'mentorship_id' => $a->mentorship_id, 'session_id' => $a->session_id]
                + $a->only(Answer::SCORES) + ['objectives_met' => $a->objectives_met, 'comment' => $a->comment, 'created_at' => $a->created_at->toIso8601ZuluString()])
            ->values()->all();
    }

    private function endOpen(Mentorship $m): bool
    {
        return in_array($m->status, [Mentorship::COMPLETED, Mentorship::CANCELLED], true)
            && $m->ended_at !== null && $m->ended_at->gte(now()->subDays(Answer::END_DAYS));
    }

    /** @param array<string, mixed> $data */
    private function save(User $user, Mentorship $m, string $kind, ?string $sessionId, array $data): Answer
    {
        $isMentor = $this->work->isMentor($m, $user);
        $comment = isset($data['comment']) ? trim((string) $data['comment']) : '';
        try {
            $answer = DB::transaction(fn () => Answer::create([
                'mentorship_id' => $m->id, 'session_id' => $sessionId, 'author_id' => $user->id,
                'about_id' => $isMentor ? $m->mentee_id : $m->mentor_id, 'author_role' => $isMentor ? 'mentor' : 'mentee', 'kind' => $kind,
                'useful' => (int) $data['useful'], 'respectful' => (int) $data['respectful'], 'relevant' => (int) $data['relevant'], 'reliable' => (int) $data['reliable'],
                'objectives_met' => $kind === 'end' ? $data['objectives_met'] : null, 'comment' => $comment === '' ? null : $comment,
            ]));
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'mentorship_feedback_session_unique') || str_contains($e->getMessage(), 'mentorship_feedback_end_unique')) {
                abort(409, 'You have already given this feedback.');
            }
            throw $e;
        }
        // The audit records that feedback was given, never the scores or comment.
        $this->audit->record('mentorship.feedback.given', $user, $answer, metadata: ['mentorship_id' => $m->id, 'kind' => $kind]);
        if ($answer->about_id !== null && $answer->respectful <= Answer::CONCERN_SCORE) {
            $this->concerns($answer->about_id, $m->id);
        }

        return $answer;
    }

    /** T11: low "respectful" from enough different people within 90 days opens one automatic report. */
    private function concerns(string $aboutId, string $mentorshipId): void
    {
        $people = Answer::where('about_id', $aboutId)->where('respectful', '<=', Answer::CONCERN_SCORE)
            ->where('created_at', '>=', now()->subDays(Answer::CONCERN_DAYS))->whereNotNull('author_id')->distinct()->count('author_id');
        if ($people >= Answer::CONCERN_PEOPLE) {
            $this->reports->automatic($aboutId, $mentorshipId);
        }
    }
}
