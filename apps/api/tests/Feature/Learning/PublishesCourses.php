<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningProvider;

/**
 * M8.10 test fixture: a trainer's course published through the real authoring and review routes. The course has a
 * required text item, an optional link item and, when asked, a final quiz.
 */
trait PublishesCourses
{
    protected const AUTHORING = '/api/v1/learning/authoring';

    protected const CHECKLIST = ['accurate' => true, 'safe' => true, 'no_collection' => true, 'fits' => true, 'summaries' => true, 'rights' => true];

    protected User $trainer;

    protected User $reviewer;

    protected function makeTrainer(string ...$extraRoles): User
    {
        $this->trainer = $this->user('training_partner', ...$extraRoles);
        $this->actingAsFresh($this->trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Mwila Phiri Training'])->assertCreated();
        $this->reviewer = $this->user('learning_reviewer');

        return $this->trainer;
    }

    protected function providerId(): string
    {
        return (string) LearningProvider::where('user_id', $this->trainer->id)->value('id');
    }

    protected function courseUrl(string $course, string $path = ''): string
    {
        return self::AUTHORING."/courses/{$course}{$path}";
    }

    /** @return array{0: string, 1: string} [course id, slug] */
    protected function publishCourse(string $title = 'Bookkeeping basics', string $issues = 'record', bool $quiz = false): array
    {
        $t = $this->trainer;
        $course = $this->actingAsFresh($t)->postJson(self::AUTHORING.'/courses', ['provider_id' => $this->providerId(), 'title' => $title])->assertCreated()->json('data.id');
        $this->actingAsFresh($t)->putJson($this->courseUrl($course, '/draft'), [
            'revision' => 1, 'summary' => 'Keep simple books for a market stall.', 'objectives' => ['Record sales'], 'issues' => $issues,
            'category_id' => LearningCategory::where('active', true)->value('id'), 'level' => 'beginner', 'estimated_hours' => 2,
        ])->assertOk();
        $module = $this->actingAsFresh($t)->postJson($this->courseUrl($course, '/modules'), ['title' => 'Getting started'])->assertCreated()->json('data.modules.0.id');
        $lesson = $this->actingAsFresh($t)->postJson($this->courseUrl($course, "/modules/{$module}/lessons"), ['title' => 'Why keep books'])->assertCreated()->json('data.modules.0.lessons.0.id');
        $this->actingAsFresh($t)->postJson($this->courseUrl($course, "/lessons/{$lesson}/items"), ['kind' => 'text', 'title' => 'Welcome', 'body' => 'Books show where money goes.', 'required' => true])->assertCreated();
        $this->actingAsFresh($t)->postJson($this->courseUrl($course, "/lessons/{$lesson}/items"), ['kind' => 'link', 'title' => 'ZRA guide', 'url' => 'https://www.zra.org.zm/small-business', 'summary' => 'Read the turnover tax page.', 'required' => false])->assertCreated();
        if ($quiz) {
            $item = collect($this->actingAsFresh($t)->postJson($this->courseUrl($course, "/lessons/{$lesson}/items"), [
                'kind' => 'quiz', 'title' => 'Final check', 'required' => true, 'is_final' => true, 'pass_mark' => 70,
            ])->assertCreated()->json('data.modules.0.lessons.0.items'))->where('kind', 'quiz')->last()['id'];
            $this->actingAsFresh($t)->postJson($this->courseUrl($course, "/items/{$item}/questions"), ['kind' => 'true_false', 'text' => 'Profit is sales minus costs.',
                'options' => [['is_correct' => true], ['is_correct' => false]]])->assertCreated();
        }
        $this->submitAndApprove($course);

        return [$course, LearningCourse::findOrFail($course)->slug];
    }

    /** Confirm rights, send the open version for review and approve it. Returns the version id. */
    protected function submitAndApprove(string $course): string
    {
        $t = $this->trainer;
        $revision = $this->actingAsFresh($t)->getJson($this->courseUrl($course))->json('data.version.revision');
        $this->actingAsFresh($t)->putJson($this->courseUrl($course, '/rights'), ['revision' => $revision, 'confirmed' => true])->assertOk();
        $revision = $this->actingAsFresh($t)->getJson($this->courseUrl($course))->json('data.version.revision');
        $version = $this->actingAsFresh($t)->postJson($this->courseUrl($course, '/submit'), ['revision' => $revision])->assertOk()->json('data.version.id');
        $this->actingAsFresh($this->reviewer)->postJson("/api/v1/admin/learning/reviews/{$version}/claim")->assertOk();
        $this->actingAsFresh($this->reviewer)->postJson("/api/v1/admin/learning/reviews/{$version}/approve", ['checklist' => self::CHECKLIST])->assertOk();

        return $version;
    }

    protected function enrolIn(string $slug, User $who): string
    {
        return $this->actingAsFresh($who)->postJson("/api/v1/learning/courses/{$slug}/enrol")->assertCreated()->json('data.id');
    }

    /** @return list<array<string, mixed>> the items of a learner's enrolment, in order */
    protected function itemsOf(string $enrolment, User $who): array
    {
        return collect($this->actingAsFresh($who)->getJson("/api/v1/learning/enrolments/{$enrolment}")->assertOk()->json('data.modules'))
            ->flatMap(fn ($m) => collect($m['lessons'])->flatMap(fn ($l) => $l['items']))->values()->all();
    }
}
