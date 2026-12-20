<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningCourseVersion;
use App\Modules\Learning\Models\LearningItem;
use App\Modules\Learning\Models\LearningItemCompletion;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Models\LearningQuizAnswer;
use App\Modules\Learning\Models\LearningQuizAttempt;
use App\Modules\Learning\Models\LearningQuizOption;
use App\Modules\Learning\Models\LearningQuizQuestion;
use App\Modules\Learning\Services\LearningExport;
use App\Modules\Learning\Services\VersionDiff;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Documents\DocumentsTestCase;

/** M8.7 (M8_7_PLAN, D-248): quizzes, marked on the server, with the answer keys kept from learners. */
class QuizTest extends DocumentsTestCase
{
    private const API = '/api/v1/learning/authoring';

    private const ADMIN = '/api/v1/admin/learning/reviews';

    private const ME = '/api/v1/learning';

    private const CHECKLIST = ['accurate' => true, 'safe' => true, 'no_collection' => true, 'fits' => true, 'summaries' => true, 'rights' => true];

    private User $trainer;

    private User $reviewer;

    private User $learner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->trainer = $this->user('training_partner');
        $this->actingAsFresh($this->trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Mwila Phiri Training'])->assertCreated();
        $this->reviewer = $this->user('learning_reviewer');
        $this->learner = $this->user('youth');
        $this->learner->forceFill(['first_name' => 'Chanda', 'last_name' => 'Mwale'])->save();
    }

    private function c(string $course, string $path = ''): string
    {
        return self::API."/courses/{$course}{$path}";
    }

    /** @return array{0: string, 1: string} a draft course with a required text in its only lesson, and that lesson's id */
    private function draft(): array
    {
        $t = $this->trainer;
        $provider = LearningProvider::where('user_id', $t->id)->value('id');
        $course = $this->actingAsFresh($t)->postJson(self::API.'/courses', ['provider_id' => $provider, 'title' => 'Bookkeeping basics'])->assertCreated()->json('data.id');
        $this->actingAsFresh($t)->putJson($this->c($course, '/draft'), [
            'revision' => 1, 'summary' => 'Keep simple books for a market stall.', 'objectives' => ['Record sales'],
            'category_id' => LearningCategory::where('active', true)->value('id'), 'level' => 'beginner', 'estimated_hours' => 2,
        ])->assertOk();
        $module = $this->actingAsFresh($t)->postJson($this->c($course, '/modules'), ['title' => 'Getting started'])->assertCreated()->json('data.modules.0.id');
        $lesson = $this->actingAsFresh($t)->postJson($this->c($course, "/modules/{$module}/lessons"), ['title' => 'Why keep books'])->assertCreated()->json('data.modules.0.lessons.0.id');
        $this->actingAsFresh($t)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'text', 'title' => 'Welcome', 'body' => 'Books show where money goes.', 'required' => true])->assertCreated();

        return [$course, $lesson];
    }

    /** A quiz item in the lesson with three questions, one of each type. Returns the quiz item id. */
    private function quiz(string $course, string $lesson, array $settings = []): string
    {
        $t = $this->trainer;
        $item = collect($this->actingAsFresh($t)->postJson($this->c($course, "/lessons/{$lesson}/items"), [
            'kind' => 'quiz', 'title' => 'Check your understanding', 'required' => true, 'is_final' => true, 'pass_mark' => 70, 'max_attempts' => 2, ...$settings,
        ])->assertCreated()->json('data.modules.0.lessons.0.items'))->where('kind', 'quiz')->last()['id'];
        $this->actingAsFresh($t)->postJson($this->c($course, "/items/{$item}/questions"), ['kind' => 'one', 'text' => 'Which book records cash?', 'options' => [
            ['text' => 'Cash book', 'is_correct' => true], ['text' => 'Diary'], ['text' => 'Phone book'],
        ]])->assertCreated();
        $this->actingAsFresh($t)->postJson($this->c($course, "/items/{$item}/questions"), ['kind' => 'several', 'text' => 'Which are costs?', 'options' => [
            ['text' => 'Rent', 'is_correct' => true], ['text' => 'Stock', 'is_correct' => true], ['text' => 'Sales'],
        ]])->assertCreated();
        $this->actingAsFresh($t)->postJson($this->c($course, "/items/{$item}/questions"), ['kind' => 'true_false', 'text' => 'Profit is sales minus costs.',
            'explanation' => 'Profit is what is left after costs.', 'options' => [['is_correct' => true], ['is_correct' => false]]])->assertCreated();

        return $item;
    }

    private function publish(string $course): void
    {
        $t = $this->trainer;
        $revision = $this->actingAsFresh($t)->getJson($this->c($course))->json('data.version.revision');
        $this->actingAsFresh($t)->putJson($this->c($course, '/rights'), ['revision' => $revision, 'confirmed' => true])->assertOk();
        $revision = $this->actingAsFresh($t)->getJson($this->c($course))->json('data.version.revision');
        $version = $this->actingAsFresh($t)->postJson($this->c($course, '/submit'), ['revision' => $revision])->assertOk()->json('data.version.id');
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/claim")->assertOk();
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/approve", ['checklist' => self::CHECKLIST])->assertOk();
    }

    /** @return array{0: string, 1: string, 2: string} course, enrolment and quiz item ids */
    private function enrolled(array $settings = []): array
    {
        [$course, $lesson] = $this->draft();
        $this->quiz($course, $lesson, $settings);
        $this->publish($course);
        $slug = LearningCourse::findOrFail($course)->slug;
        $enrolment = $this->actingAsFresh($this->learner)->postJson(self::ME."/courses/{$slug}/enrol")->assertCreated()->json('data.id');

        return [$course, $enrolment, $this->itemId($enrolment, 'Check your understanding')];
    }

    /** An item of the learner's pinned version, by title, from the learning view. */
    private function itemId(string $enrolment, string $title): string
    {
        $modules = $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$enrolment}")->assertOk()->json('data.modules');

        return collect($modules)->flatMap(fn ($m) => collect($m['lessons'])->flatMap(fn ($l) => $l['items']))->firstWhere('title', $title)['id'];
    }

    private function start(string $enrolment, string $item, ?User $who = null): TestResponse
    {
        return $this->actingAsFresh($who ?? $this->learner)->postJson(self::ME."/enrolments/{$enrolment}/items/{$item}/attempts");
    }

    /**
     * Answer every question of an open attempt. `$right`: which questions (by text) to answer correctly.
     *
     * @param  list<string>  $right
     */
    private function answerAll(string $enrolment, array $attempt, array $right): void
    {
        $choices = [
            'Which book records cash?' => [['Cash book'], ['Diary']],
            'Which are costs?' => [['Rent', 'Stock'], ['Rent']],
            'Profit is sales minus costs.' => [['True'], ['False']],
        ];
        foreach ($attempt['questions'] as $q) {
            $texts = $choices[$q['text']][in_array($q['text'], $right, true) ? 0 : 1];
            $ids = collect($q['options'])->whereIn('text', $texts)->pluck('id')->all();
            $this->actingAsFresh($this->learner)->putJson(self::ME."/enrolments/{$enrolment}/attempts/{$attempt['id']}/answers/{$q['id']}", ['option_ids' => $ids])->assertOk();
        }
    }

    private function submit(string $enrolment, string $attempt): TestResponse
    {
        return $this->actingAsFresh($this->learner)->postJson(self::ME."/enrolments/{$enrolment}/attempts/{$attempt}/submit");
    }

    private function assertNoKeys(TestResponse $res): void
    {
        $this->assertStringNotContainsString('is_correct', $res->getContent());
    }

    public function test_authors_build_quizzes_and_the_rules_hold(): void
    {
        [$course, $lesson] = $this->draft();
        $t = $this->trainer;
        // Defaults: pass mark 70 %, 3 attempts, not final.
        $res = $this->actingAsFresh($t)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'quiz', 'title' => 'Warm-up quiz'])->assertCreated();
        $warm = collect($res->json('data.modules.0.lessons.0.items'))->firstWhere('kind', 'quiz');
        $this->assertSame(['pass_mark' => 70, 'max_attempts' => 3, 'is_final' => false, 'questions' => []], $warm['quiz']);
        // Readiness says the quiz needs questions.
        $this->assertContains('Add a question to the quiz "Warm-up quiz".', array_column($this->actingAsFresh($t)->getJson($this->c($course, '/readiness'))->json('data'), 'message'));

        // Settings: limits and the final quiz must be required.
        $this->actingAsFresh($t)->putJson($this->c($course, "/items/{$warm['id']}"), ['pass_mark' => 40])->assertUnprocessable()->assertJsonValidationErrors('pass_mark');
        $this->actingAsFresh($t)->putJson($this->c($course, "/items/{$warm['id']}"), ['max_attempts' => 11])->assertUnprocessable()->assertJsonValidationErrors('max_attempts');
        $this->actingAsFresh($t)->putJson($this->c($course, "/items/{$warm['id']}"), ['is_final' => true, 'required' => false])->assertUnprocessable()->assertJsonValidationErrors('is_final');
        $this->actingAsFresh($t)->putJson($this->c($course, "/items/{$warm['id']}"), ['max_attempts' => null, 'is_final' => true])->assertOk();

        // A second final quiz takes the flag over (K11): one per version.
        $final = $this->quiz($course, $lesson);
        $items = collect($this->actingAsFresh($t)->getJson($this->c($course))->json('data.modules.0.lessons.0.items'))->keyBy('id');
        $this->assertFalse($items[$warm['id']]['quiz']['is_final']);
        $this->assertNull($items[$warm['id']]['quiz']['max_attempts']);
        $this->assertTrue($items[$final]['quiz']['is_final']);
        // Authors see the right answers and explanations.
        $questions = $items[$final]['quiz']['questions'];
        $this->assertCount(3, $questions);
        $this->assertTrue($questions[0]['options'][0]['is_correct']);
        $this->assertSame(['True', 'False'], array_column($questions[2]['options'], 'text'));
        $this->assertSame('Profit is what is left after costs.', $questions[2]['explanation']);

        // Question rules (K1, K2).
        $q = fn (array $body) => $this->actingAsFresh($t)->postJson($this->c($course, "/items/{$final}/questions"), $body);
        $q(['kind' => 'one', 'text' => 'Two right?', 'options' => [['text' => 'A', 'is_correct' => true], ['text' => 'B', 'is_correct' => true]]])->assertUnprocessable()->assertJsonValidationErrors('options');
        $q(['kind' => 'several', 'text' => 'None right?', 'options' => [['text' => 'A'], ['text' => 'B']]])->assertUnprocessable()->assertJsonValidationErrors('options');
        $q(['kind' => 'one', 'text' => 'Too few?', 'options' => [['text' => 'A', 'is_correct' => true]]])->assertUnprocessable()->assertJsonValidationErrors('options');
        $q(['kind' => 'one', 'text' => 'Too many?', 'options' => array_map(fn ($n) => ['text' => "O{$n}", 'is_correct' => $n === 1], range(1, 9))])->assertUnprocessable()->assertJsonValidationErrors('options');
        $q(['kind' => 'true_false', 'text' => 'Both?', 'options' => [['is_correct' => true], ['is_correct' => true]]])->assertUnprocessable()->assertJsonValidationErrors('options');
        $q(['kind' => 'essay', 'text' => 'Write', 'options' => []])->assertUnprocessable()->assertJsonValidationErrors('kind');
        // Questions only go on quizzes.
        $text = collect($items)->firstWhere('kind', 'text')['id'];
        $this->actingAsFresh($t)->postJson($this->c($course, "/items/{$text}/questions"), ['kind' => 'one', 'text' => 'Here?', 'options' => [['text' => 'A', 'is_correct' => true], ['text' => 'B']]])->assertNotFound();

        // Edit, reorder and remove; a question's type can't change.
        $ids = array_column($questions, 'id');
        $this->actingAsFresh($t)->putJson($this->c($course, "/questions/{$ids[0]}"), ['kind' => 'several'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->actingAsFresh($t)->putJson($this->c($course, "/questions/{$ids[0]}"), ['text' => 'Which book records money in and out?', 'options' => [['text' => 'Cash book', 'is_correct' => true], ['text' => 'Diary']]])->assertOk();
        $this->actingAsFresh($t)->putJson($this->c($course, "/items/{$final}/questions/order"), ['question_ids' => [$ids[0], $ids[1]]])->assertStatus(409);
        $res = $this->actingAsFresh($t)->putJson($this->c($course, "/items/{$final}/questions/order"), ['question_ids' => [$ids[2], $ids[0], $ids[1]]])->assertOk();
        $now = collect($res->json('data.modules.0.lessons.0.items'))->firstWhere('id', $final)['quiz']['questions'];
        $this->assertSame([$ids[2], $ids[0], $ids[1]], array_column($now, 'id'));
        $this->assertCount(2, $now[1]['options']);
        $this->actingAsFresh($t)->deleteJson($this->c($course, "/questions/{$ids[1]}"))->assertOk();
        $this->assertSame([1, 2], LearningQuizQuestion::where('item_id', $final)->orderBy('position')->pluck('position')->all());

        // Someone else can't touch the questions.
        $other = $this->user('training_partner');
        $this->actingAsFresh($other)->putJson($this->c($course, "/questions/{$ids[0]}"), ['text' => 'Mine now'])->assertNotFound();
        // The database keeps one final quiz per version, and only on a required quiz.
        $this->assertDatabaseRefuses(fn () => LearningItem::whereKey($warm['id'])->update(['is_final' => true]));
        $this->assertDatabaseRefuses(fn () => LearningItem::whereKey($final)->update(['required' => false]));
        $this->assertDatabaseRefuses(fn () => LearningItem::whereKey($text)->update(['pass_mark' => 70]));
        // "Certificate of completion" opened with M8.8 (K12, L2).
        $this->assertSame(['certificate', 'record', 'none'], $this->actingAsFresh($t)->getJson(self::API.'/options')->json('data.issues'));
    }

    public function test_a_published_quiz_is_frozen_reviewed_with_its_answers_and_copied_into_a_new_version(): void
    {
        [$course, $lesson] = $this->draft();
        $item = $this->quiz($course, $lesson);
        $t = $this->trainer;
        $revision = $this->actingAsFresh($t)->getJson($this->c($course))->json('data.version.revision');
        $this->actingAsFresh($t)->putJson($this->c($course, '/rights'), ['revision' => $revision, 'confirmed' => true])->assertOk();
        $revision = $this->actingAsFresh($t)->getJson($this->c($course))->json('data.version.revision');
        $version = $this->actingAsFresh($t)->postJson($this->c($course, '/submit'), ['revision' => $revision])->assertOk()->json('data.version.id');
        // K14: the reviewer sees the right answers.
        $review = $this->actingAsFresh($this->reviewer)->getJson(self::ADMIN."/{$version}")->assertOk();
        $quiz = collect($review->json('data.modules.0.lessons.0.items'))->firstWhere('id', $item)['quiz'];
        $this->assertTrue($quiz['questions'][0]['options'][0]['is_correct']);
        // Sent for review: frozen, here and in the database.
        $question = LearningQuizQuestion::where('item_id', $item)->value('id');
        $this->actingAsFresh($t)->putJson($this->c($course, "/questions/{$question}"), ['text' => 'Changed'])->assertStatus(409);
        $this->assertDatabaseRefuses(fn () => LearningQuizQuestion::whereKey($question)->update(['text' => 'Changed']));
        $this->assertDatabaseRefuses(fn () => LearningQuizOption::where('question_id', $question)->update(['is_correct' => false]));
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/claim")->assertOk();
        $this->actingAsFresh($this->reviewer)->postJson(self::ADMIN."/{$version}/approve", ['checklist' => self::CHECKLIST])->assertOk();

        // A new version copies the questions, options and right answers.
        $this->actingAsFresh($t)->postJson($this->c($course, '/versions'))->assertCreated();
        $copy = collect($this->actingAsFresh($t)->getJson($this->c($course))->json('data.modules.0.lessons.0.items'))->firstWhere('kind', 'quiz');
        $this->assertNotSame($item, $copy['id']);
        $this->assertSame(['pass_mark' => 70, 'max_attempts' => 2, 'is_final' => true], array_intersect_key($copy['quiz'], array_flip(['pass_mark', 'max_attempts', 'is_final'])));
        $this->assertCount(3, $copy['quiz']['questions']);
        $this->assertTrue($copy['quiz']['questions'][0]['options'][0]['is_correct']);
        // Changing a question shows as a changed quiz to the reviewer (V14).
        $this->actingAsFresh($t)->putJson($this->c($course, "/questions/{$copy['quiz']['questions'][0]['id']}"), ['text' => 'Which book records money?'])->assertOk();
        $changes = app(VersionDiff::class)->between(LearningCourseVersion::where('course_id', $course)->where('version_no', 2)->firstOrFail());
        $this->assertContains(['part' => 'item', 'title' => 'Check your understanding', 'change' => 'changed'], $changes['parts']);
    }

    public function test_a_learner_takes_a_quiz_marked_on_the_server(): void
    {
        [$course, $e, $item] = $this->enrolled();
        $welcome = $this->itemId($e, 'Welcome');
        // The learning view shows the quiz's settings and the learner's standing, never the questions or answers.
        $view = $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}")->assertOk();
        $this->assertNoKeys($view);
        $this->assertStringNotContainsString('Cash book', $view->getContent());
        $quiz = collect($view->json('data.modules.0.lessons.0.items'))->firstWhere('id', $item)['quiz'];
        $this->assertSame(70, $quiz['pass_mark']);
        $this->assertSame(2, $quiz['max_attempts']);
        $this->assertSame(3, $quiz['questions']);
        $this->assertSame(0, $quiz['attempts_used']);
        // K6: no "Mark as done" on a quiz.
        $this->actingAsFresh($this->learner)->postJson(self::ME."/enrolments/{$e}/items/{$item}/complete")->assertStatus(409)->assertJsonPath('message', 'Pass the quiz to complete it.');
        // Only quizzes can be started.
        $this->start($e, $welcome)->assertNotFound();

        // Attempt 1: started once; a second start returns the same attempt (K5); its order is stored (K8).
        $first = $this->start($e, $item)->assertCreated();
        $this->assertNoKeys($first);
        $this->start($e, $item)->assertOk()->assertJsonPath('data.id', $first->json('data.id'));
        $attempt = $first->json('data');
        // D-271: the questions come in the author's order, numbered from 1.
        $this->assertSame(['Which book records cash?', 'Which are costs?', 'Profit is sales minus costs.'], array_column($attempt['questions'], 'text'));
        $this->assertSame([1, 2, 3], array_column($attempt['questions'], 'number'));
        $this->assertSame(['True', 'False'], array_column(collect($attempt['questions'])->firstWhere('kind', 'true_false')['options'], 'text'));
        $this->assertArrayNotHasKey('explanation', $attempt['questions'][0]);
        // Answers: only this question's options; one answer means one.
        $one = collect($attempt['questions'])->firstWhere('kind', 'one');
        $several = collect($attempt['questions'])->firstWhere('kind', 'several');
        $url = self::ME."/enrolments/{$e}/attempts/{$attempt['id']}/answers";
        $this->actingAsFresh($this->learner)->putJson("{$url}/{$one['id']}", ['option_ids' => [$several['options'][0]['id']]])->assertUnprocessable();
        $this->actingAsFresh($this->learner)->putJson("{$url}/{$one['id']}", ['option_ids' => array_column($one['options'], 'id')])->assertUnprocessable();
        // Saved as the learner goes (K10), and changed again.
        $this->actingAsFresh($this->learner)->putJson("{$url}/{$one['id']}", ['option_ids' => [$one['options'][0]['id']]])->assertOk()
            ->assertJsonPath('data.questions.'.array_search($one['id'], array_column($attempt['questions'], 'id')).'.chosen', [$one['options'][0]['id']]);
        $this->answerAll($e, $attempt, ['Which book records cash?', 'Profit is sales minus costs.']);
        // 2 of 3 is 66 %: not a pass at 70 % (K3, K4). No right-or-wrong yet (K9): one attempt is left.
        $marked = $this->submit($e, $attempt['id'])->assertOk()->assertJsonPath('data.score', 66)->assertJsonPath('data.passed', false)->assertJsonPath('data.reveal', false);
        $this->assertNoKeys($marked);
        $this->assertArrayNotHasKey('right', $marked->json('data.questions.0'));
        $this->assertArrayNotHasKey('explanation', $marked->json('data.questions.0'));
        // Submitting again changes nothing; the answers are fixed.
        $this->submit($e, $attempt['id'])->assertOk()->assertJsonPath('data.score', 66);
        $this->actingAsFresh($this->learner)->putJson("{$url}/{$one['id']}", ['option_ids' => []])->assertStatus(409);

        // Attempt 2: all right, a pass. The quiz is done and, with "Welcome" marked, the course is complete.
        $this->actingAsFresh($this->learner)->postJson(self::ME."/enrolments/{$e}/items/{$welcome}/complete")->assertOk();
        $second = $this->start($e, $item)->assertCreated()->assertJsonPath('data.attempt_no', 2)->json('data');
        $this->answerAll($e, $second, ['Which book records cash?', 'Which are costs?', 'Profit is sales minus costs.']);
        $passed = $this->submit($e, $second['id'])->assertOk()->assertJsonPath('data.score', 100)->assertJsonPath('data.passed', true)->assertJsonPath('data.reveal', true);
        $this->assertNoKeys($passed);
        $this->assertTrue(collect($passed->json('data.questions'))->every(fn ($q) => $q['right'] === true));
        $this->assertSame('Profit is what is left after costs.', collect($passed->json('data.questions'))->firstWhere('kind', 'true_false')['explanation']);
        // Once passed, attempt 1 shows its right and wrong too.
        $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}/attempts/{$attempt['id']}")->assertOk()->assertJsonPath('data.reveal', true);
        $done = $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}")->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.progress.percent', 100);
        $this->assertContains($item, $done->json('data.done_item_ids'));
        $this->assertSame(LearningQuizAttempt::find($second['id'])->id, LearningItemCompletion::where('item_id', $item)->value('attempt_id'));
        // No more attempts after a pass, and no undo.
        $this->start($e, $item)->assertStatus(409);
        $this->actingAsFresh($this->learner)->deleteJson(self::ME."/enrolments/{$e}/items/{$item}/complete")->assertStatus(409);
    }

    public function test_attempt_limits_and_pass_mark_edges(): void
    {
        // One attempt, failed: the quiz is out of attempts and the course stays in progress (K7); now the learner sees
        // which questions were wrong (K9), still not which options were right.
        [, $e, $item] = $this->enrolled(['max_attempts' => 1]);
        $attempt = $this->start($e, $item)->assertCreated()->json('data');
        $this->answerAll($e, $attempt, []);
        $res = $this->submit($e, $attempt['id'])->assertOk()->assertJsonPath('data.score', 0)->assertJsonPath('data.reveal', true)
            ->assertJsonPath('data.quiz.out_of_attempts', true);
        $this->assertNoKeys($res);
        $this->assertTrue(collect($res->json('data.questions'))->every(fn ($q) => $q['right'] === false));
        $this->start($e, $item)->assertStatus(409)->assertJsonPath('message', "You've used all your attempts at this quiz.");
        $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}")->assertJsonPath('data.status', 'active');
        // An unanswered attempt submitted at once scores 0 too.
        $this->assertSame(0, LearningQuizAttempt::find($attempt['id'])->score);
    }

    public function test_the_pass_mark_is_reached_at_or_above(): void
    {
        foreach ([66 => true, 67 => false] as $mark => $passes) {
            [, $e, $item] = $this->enrolled(['pass_mark' => $mark, 'max_attempts' => null]);
            $attempt = $this->start($e, $item)->assertCreated()->json('data');
            $this->answerAll($e, $attempt, ['Which book records cash?', 'Which are costs?']);
            $this->submit($e, $attempt['id'])->assertOk()->assertJsonPath('data.score', 66)->assertJsonPath('data.passed', $passes);
            LearningCourse::query()->delete();
        }
    }

    public function test_someone_elses_attempt_is_not_found_and_the_database_guards_the_rules(): void
    {
        [$course, $e, $item] = $this->enrolled();
        $attempt = $this->start($e, $item)->assertCreated()->json('data');
        $other = $this->user('youth');
        foreach ([$other, $this->trainer, $this->reviewer, $this->user('super_admin')] as $who) {
            $this->actingAsFresh($who)->getJson(self::ME."/enrolments/{$e}/attempts/{$attempt['id']}")->assertNotFound();
            $this->actingAsFresh($who)->postJson(self::ME."/enrolments/{$e}/attempts/{$attempt['id']}/submit")->assertNotFound();
            $this->start($e, $item, $who)->assertNotFound();
        }
        $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$e}/attempts/".Str::uuid())->assertNotFound();

        // The database: one open attempt; no quiz completion without a passed attempt; submitted attempts and their
        // answers never change.
        $this->assertDatabaseRefuses(fn () => DB::table('learning_quiz_attempts')->insert([
            'id' => (string) Str::uuid(), 'enrolment_id' => $e, 'item_id' => $item, 'attempt_no' => 9, 'status' => 'started', 'question_order' => '[]', 'started_at' => now(),
        ]));
        $this->assertDatabaseRefuses(fn () => DB::table('learning_item_completions')->insert([
            'id' => (string) Str::uuid(), 'enrolment_id' => $e, 'item_id' => $item, 'completed_at' => now(),
        ]));
        $this->assertDatabaseRefuses(fn () => DB::table('learning_item_completions')->insert([
            'id' => (string) Str::uuid(), 'enrolment_id' => $e, 'item_id' => $item, 'attempt_id' => $attempt['id'], 'completed_at' => now(),
        ]));
        $this->answerAll($e, $attempt, []);
        $this->submit($e, $attempt['id'])->assertOk();
        $this->assertDatabaseRefuses(fn () => LearningQuizAttempt::whereKey($attempt['id'])->update(['score' => 100, 'passed' => true]));
        $this->assertDatabaseRefuses(fn () => LearningQuizAnswer::where('attempt_id', $attempt['id'])->delete());
        $this->assertDatabaseRefuses(fn () => LearningQuizAttempt::whereKey($attempt['id'])->delete());
        // A paused course can't start an attempt.
        LearningCourse::whereKey($course)->update(['status' => 'suspended']);
        $this->start($e, $item)->assertStatus(409);
    }

    public function test_providers_see_results_not_answers_and_records_follow_the_learner(): void
    {
        [$course, $e, $item] = $this->enrolled();
        $attempt = $this->start($e, $item)->assertCreated()->json('data');
        $this->answerAll($e, $attempt, ['Which book records cash?', 'Which are costs?', 'Profit is sales minus costs.']);
        $this->submit($e, $attempt['id'])->assertOk()->assertJsonPath('data.passed', true);

        // K13: passed, best score and attempts; never the answers.
        $res = $this->actingAsFresh($this->trainer)->getJson($this->c($course, '/learners'))->assertOk()
            ->assertJsonPath('data.0.quizzes.0.title', 'Check your understanding')->assertJsonPath('data.0.quizzes.0.passed', true)
            ->assertJsonPath('data.0.quizzes.0.best_score', 100)->assertJsonPath('data.0.quizzes.0.attempts_used', 1);
        foreach (['Rent', 'Cash book', 'option', 'Mwale'] as $private) {
            $this->assertStringNotContainsString($private, $res->getContent());
        }

        // K15: the data download has the attempt with the learner's own choices; deletion removes it.
        $export = app(LearningExport::class)->for($this->learner)['enrolments'][0];
        $this->assertSame([], $export['items_marked_done']);
        $this->assertSame(100, $export['quiz_attempts'][0]['score']);
        $choices = collect($export['quiz_attempts'][0]['answers'])->keyBy('question');
        $this->assertSame(['Rent', 'Stock'], collect($choices['Which are costs?']['chosen'])->sort()->values()->all());
        $this->assertArrayNotHasKey('is_correct', $export['quiz_attempts'][0]['answers'][0]);
        app(AccountDeletionService::class)->delete($this->learner->fresh());
        $this->assertSame(0, LearningQuizAttempt::count());
        $this->assertSame(0, LearningQuizAnswer::count());

        // A trainer can still delete their account (A16): the course, its quiz and any attempts go.
        app(AccountDeletionService::class)->delete($this->trainer->fresh());
        $this->assertSame(0, LearningQuizQuestion::count());
    }

    private function assertDatabaseRefuses(callable $write): void
    {
        try {
            DB::transaction(fn () => $write());
            $this->fail('The database accepted a write it should refuse.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
