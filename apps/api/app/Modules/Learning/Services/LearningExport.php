<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Learning\Models\LearningCertificate as Certificate;
use App\Modules\Learning\Models\LearningCohortInvitation as Invitation;
use App\Modules\Learning\Models\LearningCohortMember as Member;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningItemCompletion as Completion;
use App\Modules\Learning\Models\LearningNoticePreference;
use App\Modules\Learning\Models\LearningProvider as Provider;
use App\Modules\Learning\Models\LearningQuizAnswer as Answer;
use App\Modules\Learning\Models\LearningQuizAttempt as Attempt;
use App\Modules\Learning\Models\LearningQuizQuestion as Question;
use App\Modules\Learning\Models\LearningReview as Review;

/**
 * The learning part of a person's data download (X25; M8.3 §4.2): their trainer provider record and the courses
 * they created, with the page fields of each version. Learner records join in M8.6 and later.
 */
class LearningExport
{
    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $provider = Provider::where('user_id', $user->id)->first();

        return [
            'provider' => $provider === null ? null : [
                'public_name' => $provider->public_name, 'about' => $provider->about, 'status' => $provider->status,
                'created_at' => $provider->created_at->toIso8601ZuluString(),
            ],
            'courses_created' => Course::where('created_by', $user->id)->orderBy('created_at')->get()->map(fn (Course $c) => [
                'slug' => $c->slug, 'status' => $c->status, 'created_at' => $c->created_at->toIso8601ZuluString(),
                'versions' => Version::where('course_id', $c->id)->orderBy('version_no')->get()->map(fn (Version $v) => [
                    'version' => $v->version_no, 'status' => $v->status, 'title' => $v->title, 'summary' => $v->summary,
                    'objectives' => $v->objectives, 'level' => $v->level, 'language' => $v->language,
                    'estimated_hours' => $v->estimated_hours === null ? null : (float) $v->estimated_hours,
                    'prerequisites' => $v->prerequisites, 'third_party_material' => $v->third_party_material,
                    'rights_confirmed_at' => $v->rights_confirmed_at?->toIso8601ZuluString(),
                    // M8.4: review dates and the reviewers' messages, signed "YTP reviewer" (V8).
                    'submitted_at' => $v->submitted_at?->toIso8601ZuluString(), 'published_at' => $v->published_at?->toIso8601ZuluString(),
                    'review_messages' => Review::where('version_id', $v->id)->whereNotNull('message')->orderBy('decided_at')->get()
                        ->map(fn (Review $r) => ['decision' => $r->decision, 'from' => 'YTP reviewer', 'message' => $r->message, 'at' => $r->decided_at?->toIso8601ZuluString()])->all(),
                ])->all(),
            ])->all(),
            // M8.4: decisions this person made as a Learning Reviewer.
            'reviews_made' => Review::with('version')->where('reviewer_id', $user->id)->whereNotNull('decided_at')->orderBy('decided_at')->get()
                ->map(fn (Review $r) => ['course_version_id' => $r->version_id, 'decision' => $r->decision, 'message' => $r->message, 'at' => $r->decided_at?->toIso8601ZuluString()])->all(),
            // M8.6 (A14): the courses this person took, with their own marks.
            'enrolments' => Enrolment::with('version')->withCount('completions')->where('user_id', $user->id)->orderBy('enrolled_at')->get()->map(fn (Enrolment $e) => [
                'course' => $e->version->title, 'version' => $e->version->version_no, 'status' => $e->status, 'source' => $e->source,
                'enrolled_at' => $e->enrolled_at->toIso8601ZuluString(), 'completed_at' => $e->completed_at?->toIso8601ZuluString(),
                'withdrawn_at' => $e->withdrawn_at?->toIso8601ZuluString(), 'access_ends_at' => $e->access_ends_at?->toIso8601ZuluString(),
                'items_marked_done' => Completion::with('item')->where('enrolment_id', $e->id)->whereNull('attempt_id')->orderBy('completed_at')->get()
                    ->map(fn (Completion $c) => ['item' => $c->item?->title, 'at' => $c->completed_at->toIso8601ZuluString()])->all(),
                // M8.7 (K15): every quiz attempt, with the learner's own choices as text.
                'quiz_attempts' => Attempt::with('item')->where('enrolment_id', $e->id)->orderBy('started_at')->orderBy('attempt_no')->get()->map(fn (Attempt $a) => [
                    'quiz' => $a->item->title, 'attempt' => $a->attempt_no, 'status' => $a->status,
                    'started_at' => $a->started_at->toIso8601ZuluString(), 'submitted_at' => $a->submitted_at?->toIso8601ZuluString(),
                    'score' => $a->score, 'passed' => $a->passed,
                    'answers' => $this->answers($a),
                ])->all(),
            ])->all(),
            // M8.8 (L15): certificates and records, with any revocation and appeal.
            'certificates' => Certificate::where('user_id', $user->id)->orderBy('issued_at')->get()->map(fn (Certificate $c) => [
                'kind' => $c->kind, 'reference' => Certificate::display($c->reference), 'course' => $c->course_title, 'version' => $c->version_no,
                'provider' => $c->provider_name, 'printed_name' => $c->holder_name, 'issued_at' => $c->issued_at->toIso8601ZuluString(),
                'status' => $c->status, 'revoked_at' => $c->revoked_at?->toIso8601ZuluString(), 'revocation_reason' => $c->revocation_reason,
                'appeal' => $c->appeal_text, 'appealed_at' => $c->appealed_at?->toIso8601ZuluString(), 'appeal_outcome' => $c->appeal_outcome,
                'appeal_reason' => $c->appeal_reason,
            ])->all(),
            // M8.9 (S14): the cohorts this person joined, and invitations sent to their email.
            'cohorts' => Member::with('cohort.organisation')->where('user_id', $user->id)->orderBy('joined_at')->get()->map(fn (Member $m) => [
                'cohort' => $m->cohort->name, 'organisation' => $m->cohort->organisation->name, 'joined_through' => $m->through,
                'joined_at' => $m->joined_at->toIso8601ZuluString(), 'left_at' => $m->left_at?->toIso8601ZuluString(),
            ])->all(),
            'cohort_invitations' => Invitation::with('cohort.organisation')
                ->where(fn ($q) => $q->where('email', mb_strtolower($user->email))->orWhere('user_id', $user->id))->orderBy('sent_at')->get()
                ->map(fn (Invitation $i) => [
                    'cohort' => $i->cohort->name, 'organisation' => $i->cohort->organisation->name, 'status' => $i->status,
                    'sent_at' => $i->sent_at->toIso8601ZuluString(), 'decided_at' => $i->decided_at?->toIso8601ZuluString(),
                ])->all(),
            // M8.10 (N15): reports this person made (never the outcome for others), moderation actions about the
            // providers they speak for, and their email choices.
            'reports_made' => app(LearningReports::class)->madeBy($user),
            'moderation_notices' => app(LearningModeration::class)->forPerson($user),
            'notice_preferences' => LearningNoticePreference::where('user_id', $user->id)->orderBy('notice_group')->get(['notice_group', 'email', 'updated_at'])
                ->map(fn (LearningNoticePreference $p) => ['group' => $p->notice_group, 'email' => $p->email, 'updated_at' => $p->updated_at?->toIso8601ZuluString()])->all(),
        ];
    }

    /** @return list<array{question: string, chosen: list<string>}> the learner's own choices, never the right ones */
    private function answers(Attempt $attempt): array
    {
        $questions = Question::with('options')->whereIn('id', array_column($attempt->question_order, 'q'))->get()->keyBy('id');
        $chosen = Answer::where('attempt_id', $attempt->id)->get()->groupBy('question_id');

        return collect($attempt->question_order)->filter(fn ($e) => isset($questions[$e['q']]))->map(function (array $e) use ($questions, $chosen) {
            $q = $questions[$e['q']];
            $ids = $chosen->get($q->id, collect())->pluck('option_id')->all();

            return ['question' => $q->text, 'chosen' => $q->options->whereIn('id', $ids)->pluck('text')->values()->all()];
        })->values()->all();
    }
}
