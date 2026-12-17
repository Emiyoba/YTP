<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCertificate as Certificate;
use App\Modules\Learning\Models\LearningCertificateEvent;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningEnrolment;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Services\LearningExport;
use App\Modules\Talent\Models\TalentCertification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Documents\DocumentsTestCase;

/** M8.8 (M8_8_PLAN, D-253): certificates and records of completion, verification, revocation and the profile. */
class CertificateTest extends DocumentsTestCase
{
    private const API = '/api/v1/learning/authoring';

    private const ME = '/api/v1/learning';

    private const STAFF = '/api/v1/admin/learning/certificates';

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

    /** A published course that issues `$issues`; with a final quiz when `$quiz`. Returns [course id, slug]. */
    private function course(string $issues, bool $quiz, string $title = 'Bookkeeping basics'): array
    {
        $t = $this->trainer;
        $provider = LearningProvider::where('user_id', $t->id)->value('id');
        $course = $this->actingAsFresh($t)->postJson(self::API.'/courses', ['provider_id' => $provider, 'title' => $title])->assertCreated()->json('data.id');
        $this->actingAsFresh($t)->putJson($this->c($course, '/draft'), [
            'revision' => 1, 'summary' => 'Keep simple books for a market stall.', 'objectives' => ['Record sales'], 'issues' => $issues,
            'category_id' => LearningCategory::where('active', true)->value('id'), 'level' => 'beginner', 'estimated_hours' => 2,
        ])->assertOk();
        $module = $this->actingAsFresh($t)->postJson($this->c($course, '/modules'), ['title' => 'Getting started'])->assertCreated()->json('data.modules.0.id');
        $lesson = $this->actingAsFresh($t)->postJson($this->c($course, "/modules/{$module}/lessons"), ['title' => 'Why keep books'])->assertCreated()->json('data.modules.0.lessons.0.id');
        $this->actingAsFresh($t)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'text', 'title' => 'Welcome', 'body' => 'Books show where money goes.', 'required' => true])->assertCreated();
        if ($issues === 'certificate') {
            $this->assertContains('A certificate of completion needs a final quiz.', array_column($this->actingAsFresh($t)->getJson($this->c($course, '/readiness'))->json('data'), 'message'));
        }
        if ($quiz) {
            $item = collect($this->actingAsFresh($t)->postJson($this->c($course, "/lessons/{$lesson}/items"), [
                'kind' => 'quiz', 'title' => 'Final check', 'required' => true, 'is_final' => true, 'pass_mark' => 70,
            ])->assertCreated()->json('data.modules.0.lessons.0.items'))->where('kind', 'quiz')->last()['id'];
            $this->actingAsFresh($t)->postJson($this->c($course, "/items/{$item}/questions"), ['kind' => 'true_false', 'text' => 'Profit is sales minus costs.',
                'options' => [['is_correct' => true], ['is_correct' => false]]])->assertCreated();
        }
        $revision = $this->actingAsFresh($t)->getJson($this->c($course))->json('data.version.revision');
        $this->actingAsFresh($t)->putJson($this->c($course, '/rights'), ['revision' => $revision, 'confirmed' => true])->assertOk();
        $this->assertSame([], $this->actingAsFresh($t)->getJson($this->c($course, '/readiness'))->json('data'));
        $revision = $this->actingAsFresh($t)->getJson($this->c($course))->json('data.version.revision');
        $version = $this->actingAsFresh($t)->postJson($this->c($course, '/submit'), ['revision' => $revision])->assertOk()->json('data.version.id');
        $this->actingAsFresh($this->reviewer)->postJson("/api/v1/admin/learning/reviews/{$version}/claim")->assertOk();
        $this->actingAsFresh($this->reviewer)->postJson("/api/v1/admin/learning/reviews/{$version}/approve", ['checklist' => self::CHECKLIST])->assertOk();

        return [$course, LearningCourse::findOrFail($course)->slug];
    }

    private function enrol(string $slug, ?User $who = null): string
    {
        return $this->actingAsFresh($who ?? $this->learner)->postJson(self::ME."/courses/{$slug}/enrol")->assertCreated()->json('data.id');
    }

    /** Do every required item: mark the texts, pass the quiz. */
    private function complete(string $enrolment, ?User $who = null): void
    {
        $who ??= $this->learner;
        $items = collect($this->actingAsFresh($who)->getJson(self::ME."/enrolments/{$enrolment}")->assertOk()->json('data.modules'))
            ->flatMap(fn ($m) => collect($m['lessons'])->flatMap(fn ($l) => $l['items']));
        foreach ($items as $item) {
            if ($item['kind'] === 'quiz') {
                $attempt = $this->actingAsFresh($who)->postJson(self::ME."/enrolments/{$enrolment}/items/{$item['id']}/attempts")->assertCreated()->json('data');
                foreach ($attempt['questions'] as $q) {
                    $this->actingAsFresh($who)->putJson(self::ME."/enrolments/{$enrolment}/attempts/{$attempt['id']}/answers/{$q['id']}", [
                        'option_ids' => [collect($q['options'])->firstWhere('text', 'True')['id']],
                    ])->assertOk();
                }
                $this->actingAsFresh($who)->postJson(self::ME."/enrolments/{$enrolment}/attempts/{$attempt['id']}/submit")->assertOk();
            } elseif ($item['required']) {
                $this->actingAsFresh($who)->postJson(self::ME."/enrolments/{$enrolment}/items/{$item['id']}/complete")->assertOk();
            }
        }
        $this->assertSame('completed', LearningEnrolment::findOrFail($enrolment)->status);
    }

    private function issue(string $enrolment, string $name = 'Chanda Mwale', ?User $who = null): TestResponse
    {
        return $this->actingAsFresh($who ?? $this->learner)->postJson(self::ME."/enrolments/{$enrolment}/certificate", ['name' => $name]);
    }

    private function verify(string $reference): TestResponse
    {
        $this->resetRateLimits();
        $this->freshRequestGuards();
        $this->flushSession();

        return $this->getJson('/api/v1/public/certificates/'.$reference);
    }

    /** A certificate issued to the learner on a passed final quiz. @return array{0: string, 1: array<string, mixed>} */
    private function certified(): array
    {
        [, $slug] = $this->course('certificate', true);
        $enrolment = $this->enrol($slug);
        $this->complete($enrolment);

        return [$enrolment, $this->issue($enrolment)->assertCreated()->json('data')];
    }

    public function test_a_learner_gets_a_certificate_with_the_name_they_confirm(): void
    {
        [, $slug] = $this->course('certificate', true);
        $enrolment = $this->enrol($slug);
        $this->issue($enrolment)->assertStatus(409)->assertJsonPath('message', 'Complete the course first.');
        $view = $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$enrolment}")->json('data');
        $this->assertNull($view['can_get']);
        $this->assertSame('Chanda Mwale', $view['default_name']);

        $this->complete($enrolment);
        $view = $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$enrolment}")->json('data');
        $this->assertSame('certificate', $view['can_get']);
        $this->assertNull($view['certificate']);

        // L3: the name rules.
        foreach (['C', 'Chanda 2', '<b>Chanda</b>', str_repeat('a', 121)] as $bad) {
            $this->issue($enrolment, $bad)->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        // Someone else can't issue it.
        $this->issue($enrolment, 'Chanda Mwale', $this->user('youth'))->assertNotFound();

        $certificate = $this->issue($enrolment, "  Chanda  N'gandu-Mwale ")->assertCreated()->json('data');
        $this->assertSame("Chanda N'gandu-Mwale", $certificate['holder_name']);
        $this->assertSame('certificate', $certificate['kind']);
        $this->assertSame('valid', $certificate['status']);
        $this->assertMatchesRegularExpression('/^YTP-[2-9A-HJ-NP-Z]{4}(-[2-9A-HJ-NP-Z]{4}){3}$/', $certificate['reference']);
        $this->assertSame('Bookkeeping basics', $certificate['course_title']);
        $this->assertSame('Mwila Phiri Training', $certificate['provider_name']);
        $this->assertStringEndsWith('/certificates/verify/'.$certificate['reference'], $certificate['verify_url']);
        // L16: asking again returns the same one.
        $this->assertSame($certificate['id'], $this->issue($enrolment, 'Someone Else')->assertOk()->json('data.id'));
        $this->assertSame(1, Certificate::count());
        $this->assertSame("Chanda N'gandu-Mwale", Certificate::value('holder_name'));

        $view = $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$enrolment}")->json('data');
        $this->assertNull($view['can_get']);
        $this->assertSame($certificate['reference'], $view['certificate']['reference']);
        $this->assertSame($certificate['id'], $this->actingAsFresh($this->learner)->getJson(self::ME.'/certificates')->json('data.0.id'));
        $this->actingAsFresh($this->user('youth'))->getJson(self::ME."/certificates/{$certificate['id']}")->assertNotFound();
        $this->assertSame(['issued'], LearningCertificateEvent::pluck('event')->all());
    }

    public function test_records_of_completion_and_courses_that_issue_nothing(): void
    {
        [, $record] = $this->course('record', false, 'Market prices');
        $enrolment = $this->enrol($record);
        $this->complete($enrolment);
        $this->assertSame('record', $this->issue($enrolment)->assertCreated()->json('data.kind'));

        [, $none] = $this->course('none', false, 'Saving tips');
        $other = $this->enrol($none);
        $this->complete($other);
        $this->assertNull($this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$other}")->json('data.can_get'));
        $this->issue($other)->assertStatus(409)->assertJsonPath('message', "This course doesn't issue a certificate or record.");
        $this->assertSame(1, Certificate::count());
    }

    public function test_anyone_can_verify_a_reference_and_see_only_the_public_fields(): void
    {
        [, $certificate] = $this->certified();
        $res = $this->verify($certificate['reference'])->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertSame(['reference', 'available', 'kind', 'holder_name', 'course_title', 'version_no', 'provider_name', 'issued_on', 'status', 'revoked_on', 'replaced_by'], array_keys($res->json('data')));
        $this->assertSame('Chanda Mwale', $res->json('data.holder_name'));
        $this->assertSame('valid', $res->json('data.status'));
        $this->assertStringNotContainsString($this->learner->email, $res->getContent());
        // Typed loosely: lower case, spaces or no dashes.
        $plain = strtolower(str_replace('-', ' ', $certificate['reference']));
        $this->verify(rawurlencode($plain))->assertOk()->assertJsonPath('data.reference', $certificate['reference']);
        // Unknown references: a plain 404.
        $this->verify('YTP-2222-2222-2222-2222')->assertNotFound()->assertJsonPath('message', "We can't confirm this reference.");
        // L16: 30 a minute per address.
        $this->resetRateLimits();
        for ($i = 0; $i < 30; $i++) {
            $this->getJson('/api/v1/public/certificates/YTP-2222-2222-2222-2222')->assertNotFound();
        }
        $this->getJson('/api/v1/public/certificates/'.$certificate['reference'])->assertStatus(429);
    }

    public function test_the_holder_downloads_the_pdf_and_adds_it_to_their_profile(): void
    {
        [, $certificate] = $this->certified();
        $pdf = $this->actingAsFresh($this->learner)->get(self::ME."/certificates/{$certificate['id']}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAsFresh($this->user('youth'))->get(self::ME."/certificates/{$certificate['id']}/pdf")->assertNotFound();

        // L8: on the profile as verified, removable but never editable.
        $this->actingAsFresh($this->learner)->postJson(self::ME."/certificates/{$certificate['id']}/profile")->assertOk()->assertJsonPath('data.on_profile', true);
        $this->actingAsFresh($this->learner)->postJson(self::ME."/certificates/{$certificate['id']}/profile")->assertOk();
        $this->assertSame(1, TalentCertification::count());
        $row = $this->actingAsFresh($this->learner)->getJson('/api/v1/me/talent/certifications')->assertOk()->json('data.0');
        $this->assertSame('ytp_learning', $row['source']);
        $this->assertSame(['status' => 'verified', 'label' => 'Issued through YTP, verifiable'], $row['verification']);
        $this->assertSame('Bookkeeping basics', $row['name']);
        $this->assertSame('Mwila Phiri Training', $row['issuer']);
        $this->assertStringEndsWith('/certificates/verify/'.$certificate['reference'], $row['verify_url']);
        $this->actingAsFresh($this->learner)->patchJson("/api/v1/me/talent/certifications/{$row['id']}", ['name' => 'Changed', 'issuer' => 'Me'])
            ->assertStatus(409);
        $this->assertSame('Bookkeeping basics', TalentCertification::value('name'));

        // The database: no edits to a YTP row; nobody else's certificate; every other row stays self-declared (D-051).
        $this->assertDatabaseRefuses(fn () => TalentCertification::query()->update(['name' => 'Changed']));
        $other = $this->user('youth');
        $this->assertDatabaseRefuses(fn () => (new TalentCertification)->forceFill(['user_id' => $other->id, 'name' => 'Copied', 'issuer' => 'YTP',
            'source' => 'ytp_learning', 'learning_certificate_id' => $certificate['id'], 'credential_id' => Certificate::value('reference'),
            'verification_status' => 'verified', 'verified_at' => now()])->save());
        $this->assertDatabaseRefuses(fn () => (new TalentCertification)->forceFill(['user_id' => $other->id, 'name' => 'My course', 'issuer' => 'Someone',
            'verification_status' => 'verified', 'verified_at' => now()])->save());

        // Removing it from the profile.
        $this->actingAsFresh($this->learner)->deleteJson("/api/v1/me/talent/certifications/{$row['id']}")->assertNoContent();
        $this->assertSame(0, TalentCertification::count());
        $this->assertEqualsCanonicalizing(['issued', 'added_to_profile', 'removed_from_profile'], LearningCertificateEvent::pluck('event')->all());
    }

    public function test_administrators_revoke_and_a_different_one_decides_the_appeal(): void
    {
        [, $certificate] = $this->certified();
        $id = $certificate['id'];
        $this->actingAsFresh($this->learner)->postJson(self::ME."/certificates/{$id}/profile")->assertOk();
        $admin = $this->user('iaz_admin');
        $second = $this->user('iaz_admin');

        // Only `learning.certificates.manage`.
        $this->actingAsFresh($this->reviewer)->postJson(self::STAFF."/{$id}/revoke", ['reason' => 'The quiz answers were shared.'])->assertForbidden();
        $found = $this->actingAsFresh($admin)->getJson(self::STAFF.'?reference='.urlencode(strtolower($certificate['reference'])))->assertOk()->json('data');
        $this->assertSame($id, $found[0]['id']);
        $this->actingAsFresh($admin)->postJson(self::STAFF."/{$id}/revoke", ['reason' => 'Short'])->assertUnprocessable();
        $this->actingAsFresh($admin)->postJson(self::STAFF."/{$id}/revoke", ['reason' => 'The quiz answers were shared.'])->assertOk()->assertJsonPath('data.status', 'revoked');
        $this->actingAsFresh($admin)->postJson(self::STAFF."/{$id}/revoke", ['reason' => 'The quiz answers were shared.'])->assertStatus(409);
        // L9: off the profile; the holder sees the reason; the public page shows the date, never the reason.
        $this->assertSame(0, TalentCertification::count());
        $mine = $this->actingAsFresh($this->learner)->getJson(self::ME."/certificates/{$id}")->json('data');
        $this->assertSame('The quiz answers were shared.', $mine['revocation_reason']);
        $this->assertTrue($mine['can_appeal']);
        $public = $this->verify($certificate['reference'])->json('data');
        $this->assertSame('revoked', $public['status']);
        $this->assertNotNull($public['revoked_on']);
        $this->assertStringNotContainsString('shared', json_encode($public));
        $this->actingAsFresh($this->learner)->get(self::ME."/certificates/{$id}/pdf")->assertStatus(409);
        $this->actingAsFresh($this->learner)->postJson(self::ME."/certificates/{$id}/profile")->assertStatus(409);

        // L11: one appeal, decided by someone other than the revoker.
        $this->actingAsFresh($this->user('youth'))->postJson(self::ME."/certificates/{$id}/appeal", ['text' => 'I worked alone on every question.'])->assertNotFound();
        $this->actingAsFresh($this->learner)->postJson(self::ME."/certificates/{$id}/appeal", ['text' => 'I worked alone on every question.'])->assertOk();
        $this->actingAsFresh($this->learner)->postJson(self::ME."/certificates/{$id}/appeal", ['text' => 'Please look again at my answers.'])->assertStatus(409);
        $this->assertSame($id, $this->actingAsFresh($second)->getJson(self::STAFF.'/appeals')->json('data.0.id'));
        $this->actingAsFresh($admin)->postJson(self::STAFF."/{$id}/appeal", ['outcome' => 'restored', 'reason' => 'Looked again myself.'])->assertForbidden();
        $this->assertFalse($this->actingAsFresh($admin)->getJson(self::STAFF."/{$id}")->json('data.can_decide'));
        $this->actingAsFresh($second)->postJson(self::STAFF."/{$id}/appeal", ['outcome' => 'restored', 'reason' => 'The answers were the learner\'s own.'])
            ->assertOk()->assertJsonPath('data.status', 'valid');
        $this->actingAsFresh($second)->postJson(self::STAFF."/{$id}/appeal", ['outcome' => 'kept', 'reason' => 'Changing my mind now.'])->assertStatus(409);
        $this->assertSame('valid', $this->verify($certificate['reference'])->json('data.status'));
        $this->assertSame(2, AuditLog::where('action', 'like', 'learning.certificate.%')->count());
        // The restored certificate isn't put back on the profile; the holder can add it again.
        $this->assertSame(0, TalentCertification::count());
        $this->actingAsFresh($this->learner)->postJson(self::ME."/certificates/{$id}/profile")->assertOk();
        $this->assertEqualsCanonicalizing(['issued', 'added_to_profile', 'revoked', 'appealed', 'restored', 'added_to_profile'], LearningCertificateEvent::where('certificate_id', $id)->pluck('event')->all());
    }

    public function test_a_reissue_gets_a_new_reference_and_the_old_one_shows_replaced(): void
    {
        [$enrolment, $certificate] = $this->certified();
        $this->actingAsFresh($this->learner)->postJson(self::ME."/certificates/{$certificate['id']}/profile")->assertOk();
        $admin = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->postJson(self::STAFF."/{$certificate['id']}/reissue", ['name' => 'Chanda 2', 'reason' => 'Spelling of the surname.'])->assertUnprocessable();
        $new = $this->actingAsFresh($admin)->postJson(self::STAFF."/{$certificate['id']}/reissue", ['name' => 'Chanda Mwale-Banda', 'reason' => 'Spelling of the surname.'])
            ->assertOk()->json('data');
        $this->assertNotSame($certificate['reference'], $new['reference']);
        $this->assertSame($certificate['reference'], $new['replaces']['reference']);
        $this->assertSame('Chanda Mwale-Banda', $new['holder_name']);
        $old = $this->verify($certificate['reference'])->json('data');
        $this->assertSame('replaced', $old['status']);
        $this->assertSame($new['reference'], $old['replaced_by']);
        $this->assertSame('Chanda Mwale-Banda', $this->verify($new['reference'])->json('data.holder_name'));
        // The profile row moved to the new certificate; the learner's view shows the new one.
        $this->assertSame($new['id'], TalentCertification::value('learning_certificate_id'));
        $this->assertSame($new['id'], $this->actingAsFresh($this->learner)->getJson(self::ME."/enrolments/{$enrolment}")->json('data.certificate.id'));
        $this->assertCount(1, $this->actingAsFresh($this->learner)->getJson(self::ME.'/certificates')->json('data'));
        $this->actingAsFresh($admin)->postJson(self::STAFF."/{$certificate['id']}/reissue", ['name' => 'Chanda Mwale', 'reason' => 'Spelling of the surname.'])->assertStatus(409);
    }

    public function test_the_database_keeps_certificates_as_issued(): void
    {
        [$enrolment, $certificate] = $this->certified();
        $c = Certificate::findOrFail($certificate['id']);
        $this->assertDatabaseRefuses(fn () => $c->update(['holder_name' => 'Someone Else']));
        $this->assertDatabaseRefuses(fn () => $c->update(['course_title' => 'Advanced accounting']));
        $this->assertDatabaseRefuses(fn () => $c->update(['reference' => 'YTP-2222222222222222']));
        $this->assertDatabaseRefuses(fn () => $c->update(['status' => 'replaced']));
        $this->assertDatabaseRefuses(fn () => $c->delete());
        $this->assertDatabaseRefuses(fn () => DB::table('learning_certificate_events')->update(['reason' => 'Changed']));
        $this->assertDatabaseRefuses(fn () => DB::table('learning_certificate_events')->delete());
        // L16: one current certificate per enrolment, and only as the version says.
        $copy = fn (array $extra) => Certificate::create([
            ...$c->only(['kind', 'user_id', 'enrolment_id', 'course_id', 'version_id', 'holder_name', 'course_title', 'version_no', 'provider_name']),
            'reference' => 'YTP-3333333333333333', 'issued_at' => now(), ...$extra,
        ]);
        $this->assertDatabaseRefuses(fn () => $copy([]));
        $this->assertDatabaseRefuses(fn () => $copy(['kind' => 'record']));
        // Not for an unfinished enrolment.
        [, $slug] = $this->course('certificate', true, 'Second course');
        $other = $this->enrol($slug);
        $this->assertDatabaseRefuses(fn () => $copy(['enrolment_id' => $other, 'course_id' => LearningEnrolment::findOrFail($other)->course_id,
            'version_id' => LearningEnrolment::findOrFail($other)->version_id, 'course_title' => 'Second course']));
        $this->assertSame(1, Certificate::count());
        $this->assertSame('Chanda Mwale', $c->fresh()->holder_name);
    }

    public function test_certificates_outlive_the_course_and_become_tombstones_with_the_account(): void
    {
        [$enrolment, $certificate] = $this->certified();
        $this->actingAsFresh($this->learner)->postJson(self::ME."/certificates/{$certificate['id']}/profile")->assertOk();

        // L13: the provider sees the kind, never the reference or the printed name.
        $learners = $this->actingAsFresh($this->trainer)->getJson($this->c(Certificate::value('course_id'), '/learners'))->assertOk();
        $this->assertSame('certificate', $learners->json('data.0.certificate'));
        $this->assertStringNotContainsString($certificate['reference'], $learners->getContent());
        $this->assertStringNotContainsString('Mwale', $learners->getContent());

        // L15: the data download lists it.
        $export = app(LearningExport::class)->for($this->learner->fresh());
        $this->assertSame($certificate['reference'], $export['certificates'][0]['reference']);
        $this->assertSame('Chanda Mwale', $export['certificates'][0]['printed_name']);

        // L4: the trainer's account deletion takes the course (A16) but not the certificate.
        app(AccountDeletionService::class)->delete($this->trainer->fresh());
        $this->assertSame(0, LearningCourse::count());
        $kept = Certificate::findOrFail($certificate['id']);
        $this->assertNull($kept->course_id);
        $this->assertNull($kept->enrolment_id);
        $this->assertSame('valid', $kept->status);
        $this->assertSame('Bookkeeping basics', $this->verify($certificate['reference'])->json('data.course_title'));
        $this->actingAsFresh($this->learner)->get(self::ME."/certificates/{$certificate['id']}/pdf")->assertOk();

        // L15: the holder's account deletion leaves a nameless record.
        app(AccountDeletionService::class)->delete($this->learner->fresh());
        $tomb = Certificate::findOrFail($certificate['id']);
        $this->assertNull($tomb->holder_name);
        $this->assertNull($tomb->user_id);
        $this->assertSame(0, TalentCertification::count());
        $this->assertSame(['reference' => $certificate['reference'], 'available' => false], $this->verify($certificate['reference'])->json('data'));
    }

    private function assertDatabaseRefuses(callable $write): void
    {
        try {
            DB::transaction(function () use ($write) {
                $write();
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('The database accepted a write it should refuse.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
