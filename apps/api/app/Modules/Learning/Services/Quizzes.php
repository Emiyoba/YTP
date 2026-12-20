<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningItemCompletion as Completion;
use App\Modules\Learning\Models\LearningQuizAnswer as Answer;
use App\Modules\Learning\Models\LearningQuizAttempt as Attempt;
use App\Modules\Learning\Models\LearningQuizQuestion as Question;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Taking quizzes (M8.7, D-248). The server shuffles (K8), keeps the answers as the learner goes (K10), marks (K3, K4)
 * and completes the quiz item on a pass (K6). The right options never leave this class except as a right-or-wrong per
 * question, and only once the learner has passed or used every attempt (K9, R11). Someone else's attempt is 404.
 */
class Quizzes
{
    public function __construct(private readonly Enrolments $enrolments) {}

    /**
     * Where the learner stands on each quiz of their pinned version, keyed by item id (for the learning view).
     *
     * @return array<string, array<string, mixed>>
     */
    public function states(Enrolment $enrolment): array
    {
        $quizzes = $this->enrolments->items($enrolment->version_id)->where('kind', Item::QUIZ);
        if ($quizzes->isEmpty()) {
            return [];
        }
        $attempts = Attempt::where('enrolment_id', $enrolment->id)->orderBy('attempt_no')->get()->groupBy('item_id');
        $counts = Question::whereIn('item_id', $quizzes->pluck('id'))->groupBy('item_id')->selectRaw('item_id, count(*) as n')->pluck('n', 'item_id');

        return $quizzes->mapWithKeys(fn (Item $i) => [$i->id => [
            ...$this->state($i, $attempts->get($i->id, collect())),
            'questions' => (int) ($counts[$i->id] ?? 0),
        ]])->all();
    }

    /**
     * @param  Collection<int, Attempt>  $attempts  this learner's attempts at this quiz
     * @return array<string, mixed>
     */
    public function state(Item $item, Collection $attempts): array
    {
        $submitted = $attempts->where('status', Attempt::SUBMITTED)->sortBy('attempt_no')->values();
        $passed = $submitted->contains('passed', true);
        $used = $submitted->count();
        $out = ! $passed && $item->max_attempts !== null && $used >= $item->max_attempts;

        return [
            'pass_mark' => $item->pass_mark, 'max_attempts' => $item->max_attempts, 'is_final' => $item->is_final,
            'attempts_used' => $used, 'best_score' => $submitted->max('score'), 'passed' => $passed, 'out_of_attempts' => $out,
            'open_attempt_id' => $attempts->firstWhere('status', Attempt::STARTED)?->id,
            'last_attempt_id' => $submitted->last()?->id,
        ];
    }

    /** K5, K8: start an attempt, or return the open one. */
    public function start(User $user, string $enrolmentId, string $itemId): Attempt
    {
        return DB::transaction(function () use ($user, $enrolmentId, $itemId) {
            $enrolment = $this->enrolments->lockedActive($user, $enrolmentId);
            $item = $this->enrolments->item($enrolment, $itemId);
            abort_unless($item->kind === Item::QUIZ, 404);
            $attempts = Attempt::where('enrolment_id', $enrolment->id)->where('item_id', $item->id)->get();
            $state = $this->state($item, $attempts);
            abort_if($state['passed'], 409, 'You passed this quiz.');
            if ($state['open_attempt_id'] !== null) {
                return $attempts->firstWhere('id', $state['open_attempt_id']);
            }
            abort_if($state['out_of_attempts'], 409, "You've used all your attempts at this quiz.");
            $questions = Question::with('options')->where('item_id', $item->id)->orderBy('position')->get();
            abort_if($questions->isEmpty(), 409, 'This quiz has no questions.');

            $attempt = Attempt::create([
                'enrolment_id' => $enrolment->id, 'item_id' => $item->id, 'attempt_no' => ((int) $attempts->max('attempt_no')) + 1,
                'status' => Attempt::STARTED, 'started_at' => now(),
                // D-271: questions in the author's order; options are still shuffled (K8), except true or false.
                'question_order' => $questions->map(fn (Question $q) => [
                    'q' => $q->id,
                    'o' => ($q->kind === Question::TRUE_FALSE ? $q->options : $q->options->shuffle())->pluck('id')->values()->all(),
                ])->values()->all(),
            ]);
            $enrolment->forceFill(['last_activity_at' => now()])->save();

            return $attempt;
        });
    }

    /** The learner's own attempt, or 404. */
    public function own(User $user, string $enrolmentId, string $attemptId): Attempt
    {
        $enrolment = $this->enrolments->own($user, $enrolmentId);
        $attempt = Attempt::with('item')->where('enrolment_id', $enrolment->id)->find($attemptId);
        abort_if($attempt === null, 404);
        $attempt->setRelation('enrolment', $enrolment);

        return $attempt;
    }

    /**
     * K10: replace the options chosen for one question while the attempt is open.
     *
     * @param  list<string>  $optionIds
     */
    public function answer(User $user, string $enrolmentId, string $attemptId, string $questionId, array $optionIds): Attempt
    {
        return DB::transaction(function () use ($user, $enrolmentId, $attemptId, $questionId, $optionIds) {
            $enrolment = $this->enrolments->lockedActive($user, $enrolmentId);
            $attempt = Attempt::where('enrolment_id', $enrolment->id)->lockForUpdate()->find($attemptId);
            abort_if($attempt === null, 404);
            abort_unless($attempt->status === Attempt::STARTED, 409, 'These answers are already submitted.');
            $entry = collect($attempt->question_order)->firstWhere('q', $questionId);
            abort_if($entry === null, 404);
            $optionIds = array_values(array_unique($optionIds));
            if (array_diff($optionIds, $entry['o']) !== []) {
                throw ValidationException::withMessages(['option_ids' => 'Choose from this question\'s options.']);
            }
            $kind = Question::whereKey($questionId)->value('kind');
            if ($kind !== Question::SEVERAL && count($optionIds) > 1) {
                throw ValidationException::withMessages(['option_ids' => 'Choose one answer.']);
            }
            Answer::where('attempt_id', $attempt->id)->where('question_id', $questionId)->delete();
            foreach ($optionIds as $optionId) {
                Answer::create(['attempt_id' => $attempt->id, 'question_id' => $questionId, 'option_id' => $optionId]);
            }
            $enrolment->forceFill(['last_activity_at' => now()])->save();

            return $attempt;
        });
    }

    /** K3, K4, K6: mark on the server; a pass completes the quiz item. Repeated or simultaneous submits mark once. */
    public function submit(User $user, string $enrolmentId, string $attemptId): Attempt
    {
        return DB::transaction(function () use ($user, $enrolmentId, $attemptId) {
            $enrolment = $this->enrolments->locked($user, $enrolmentId);
            $attempt = Attempt::with('item')->where('enrolment_id', $enrolment->id)->lockForUpdate()->find($attemptId);
            abort_if($attempt === null, 404);
            if ($attempt->status === Attempt::SUBMITTED) {
                return $attempt;
            }
            abort_unless($enrolment->status === Enrolment::ACTIVE, 409, 'This course is no longer active, so the quiz can\'t be submitted.');

            $right = $this->marks($attempt);
            $total = count($right);
            $score = $total === 0 ? 0 : intdiv(count(array_filter($right)) * 100, $total);
            $passed = $score >= (int) $attempt->item->pass_mark;
            $attempt->forceFill(['status' => Attempt::SUBMITTED, 'submitted_at' => now(), 'score' => $score, 'passed' => $passed])->save();
            if ($passed) {
                Completion::query()->insertOrIgnore([
                    'id' => (string) Str::uuid(), 'enrolment_id' => $enrolment->id, 'item_id' => $attempt->item_id,
                    'attempt_id' => $attempt->id, 'completed_at' => now(),
                ]);
            }
            $enrolment->forceFill(['last_activity_at' => now()])->save();
            app(LearnerNotices::class)->quizResult($attempt, $enrolment); // M8.10 (N4): the list only
            $this->enrolments->settle($enrolment);

            return $attempt;
        });
    }

    /**
     * What the learner sees of one attempt. While open: the questions in the order stored at the start (the author's, D-271) with the options chosen
     * so far. Once submitted: the score and whether it passed, and (K9) right or wrong with the explanations only once
     * the quiz is passed or every attempt is used. Never which options are right.
     *
     * @return array<string, mixed>
     */
    public function view(Attempt $attempt): array
    {
        $item = $attempt->item;
        $state = $this->state($item, Attempt::where('enrolment_id', $attempt->enrolment_id)->where('item_id', $item->id)->get());
        $questions = Question::with('options')->where('item_id', $item->id)->get()->keyBy('id');
        $chosen = Answer::where('attempt_id', $attempt->id)->get()->groupBy('question_id')->map(fn ($rows) => $rows->pluck('option_id')->values()->all());
        $reveal = $attempt->status === Attempt::SUBMITTED && ($state['passed'] || $state['out_of_attempts']);
        $right = $reveal ? $this->marks($attempt) : [];

        return [
            'id' => $attempt->id, 'attempt_no' => $attempt->attempt_no, 'status' => $attempt->status,
            'started_at' => $attempt->started_at->toIso8601ZuluString(), 'submitted_at' => $attempt->submitted_at?->toIso8601ZuluString(),
            'score' => $attempt->score, 'passed' => $attempt->passed,
            'quiz' => ['item_id' => $item->id, 'title' => $item->title, ...$state, 'questions' => $questions->count()],
            'reveal' => $reveal,
            'questions' => collect($attempt->question_order)->filter(fn ($e) => isset($questions[$e['q']]))->values()->map(function (array $e, int $n) use ($questions, $chosen, $reveal, $right) {
                $q = $questions[$e['q']];
                $options = $q->options->keyBy('id');

                return [
                    'id' => $q->id, 'number' => $n + 1, 'kind' => $q->kind, 'text' => $q->text,
                    'options' => collect($e['o'])->filter(fn ($id) => isset($options[$id]))->map(fn ($id) => ['id' => $id, 'text' => $options[$id]->text])->values()->all(),
                    'chosen' => $chosen->get($q->id, []),
                    ...($reveal ? ['right' => $right[$q->id] ?? false, 'explanation' => $q->explanation] : []),
                ];
            })->all(),
        ];
    }

    /**
     * K3: each question of the attempt right (exactly the right options chosen) or wrong.
     *
     * @return array<string, bool> by question id
     */
    private function marks(Attempt $attempt): array
    {
        $ids = array_column($attempt->question_order, 'q');
        $questions = Question::with('options')->whereIn('id', $ids)->get()->keyBy('id');
        $chosen = Answer::where('attempt_id', $attempt->id)->get()->groupBy('question_id');
        $marks = [];
        foreach ($ids as $id) {
            $q = $questions[$id] ?? null;
            if ($q === null) {
                continue;
            }
            $want = $q->options->where('is_correct', true)->pluck('id')->sort()->values()->all();
            $got = $chosen->get($id, collect())->pluck('option_id')->sort()->values()->all();
            $marks[$id] = $got !== [] && $got === $want;
        }

        return $marks;
    }
}
