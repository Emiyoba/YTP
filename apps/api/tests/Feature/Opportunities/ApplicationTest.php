<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Documents\Models\Document;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Models\ApplicationView;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\TalentExperience;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M3.5 (D-102, D-107, M3_PLAN §M3.5): applications. A young person sends one application per open
 * posting with a saved CV version, clean documents, a cover note and answers; the organisation sees
 * a fixed copy, moves the status forward and keeps internal notes; every file opening is shown to
 * the applicant; withdrawn applications can be deleted; old ones are anonymised.
 */
class ApplicationTest extends DocumentsTestCase
{
    private const SPA = ['Referer' => 'http://localhost:3000/', 'Accept' => '*/*'];

    private User $owner;

    private string $org;

    private string $posting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withRoles('employer')->create();
        $this->org = $this->actingAs($this->owner)->postJson('/api/v1/employer/organisations', ['name' => 'Copperbelt Solar Ltd', 'type' => 'company', 'contact_email' => 'hiring@solar.example'])
            ->assertCreated()->json('data.id');
        DB::table('organisations')->where('id', $this->org)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $this->org)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear()]);
        $this->posting = $this->publishPosting($this->owner);
    }

    private function publishPosting(User $creator, array $overrides = []): string
    {
        $id = $this->actingAs($creator)->postJson("/api/v1/employer/organisations/{$this->org}/postings", array_replace([
            'type' => 'job', 'title' => 'Solar technician', 'description' => 'Install systems.', 'responsibilities' => 'Install panels.',
            'requirements' => 'A certificate.', 'experience_level' => 'entry', 'province_id' => Province::where('slug', 'copperbelt')->value('id'),
            'work_arrangement' => 'on_site', 'employment_type' => 'full_time', 'openings' => 1,
            'closing_date' => now('Africa/Lusaka')->addDays(30)->toDateString(),
            'questions' => ['Do you hold a driving licence?', 'When can you start?'],
        ], $overrides))->assertCreated()->json('data.id');
        $this->actingAs($creator)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$id}/publish", ['confirm_no_fees' => true])->assertOk();

        return $id;
    }

    /** A young person with a profile and a saved builder CV version. @return array{0: User, 1: string} */
    private function applicant(): array
    {
        $user = $this->youth();
        $this->saveProfile($user)->assertSuccessful();
        (new TalentExperience)->forceFill(['user_id' => $user->id, 'type' => 'employment', 'title' => 'Electrician', 'organisation' => 'ZESCO',
            'start_date' => '2023-01-01', 'is_current' => true, 'position' => 0])->save();
        $cv = $this->actingAs($user)->postJson('/api/v1/me/cvs', ['title' => 'Technician CV', 'template' => 'classic'])->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/v1/me/cvs/{$cv}/versions")->assertCreated();

        return [$user, CvVersion::where('cv_id', $cv)->value('id')];
    }

    private function evidence(User $user, string $name = 'certificate.pdf'): string
    {
        return $this->actingAs($user)->post('/api/v1/me/documents', ['file' => $this->file($name, $this->pdfBytes($name))], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.id');
    }

    private function apply(User $user, string $cv, array $extra = []): TestResponse
    {
        return $this->actingAs($user)->postJson('/api/v1/me/applications', $extra + ['posting_id' => $this->posting, 'cv_version_id' => $cv]);
    }

    private function employerUrl(string $suffix = ''): string
    {
        return "/api/v1/employer/organisations/{$this->org}/postings/{$this->posting}/applications{$suffix}";
    }

    public function test_a_young_person_reviews_then_sends_an_application_with_a_fixed_copy(): void
    {
        [$user, $cv] = $this->applicant();
        $doc = $this->evidence($user);
        $body = ['document_ids' => [$doc], 'cover_note' => "I install\u{0007} solar systems.", 'answers' => ['Yes', '']];

        $options = $this->actingAs($user)->getJson("/api/v1/me/applications/options?posting={$this->posting}")->assertOk()->json('data');
        $this->assertSame([$cv], array_column($options['cv_versions'], 'id'));
        $this->assertSame([$doc], array_column($options['documents'], 'id'));
        $this->assertSame(['Do you hold a driving licence?', 'When can you start?'], $options['posting']['questions']);

        $preview = $this->actingAs($user)->postJson('/api/v1/me/applications/preview', $body + ['posting_id' => $this->posting, 'cv_version_id' => $cv])->assertOk()->json('data');
        $this->assertSame('I install solar systems.', $preview['cover_note']);
        $this->assertSame([['question' => 'Do you hold a driving licence?', 'answer' => 'Yes'], ['question' => 'When can you start?', 'answer' => null]], $preview['answers']);
        $this->assertTrue($preview['profile']['self_declared']);
        $this->assertArrayNotHasKey('referees', $preview['profile']['sections']);
        $this->assertSame(0, Application::count(), 'The review saves nothing');

        $sent = $this->apply($user, $cv, $body)->assertCreated()->json('data');
        $this->assertSame(['submitted', 'builder', true], [$sent['status'], $sent['cv']['source'], $sent['can_withdraw']]);
        $this->apply($user, $cv)->assertUnprocessable()->assertJsonValidationErrors('posting');

        // Later profile and CV changes never alter what was sent.
        $application = Application::sole();
        $content = $application->cv_content;
        $user->forceFill(['first_name' => 'Renamed'])->save();
        $this->actingAs($user)->deleteJson('/api/v1/me/cvs/'.CvVersion::findOrFail($cv)->cv_id)->assertNoContent();
        $fresh = $application->fresh();
        $this->assertEquals($content, $fresh->cv_content);
        $this->assertNull($fresh->cv_version_id, 'The builder CV can go; its content stays with the application');
        $this->assertStringNotContainsString('Renamed', $fresh->profile_snapshot['name']);
        $this->assertEquals(['application_id' => $application->id, 'posting_id' => $this->posting, 'documents' => 1], AuditLog::where('action', 'application.submitted')->sole()->metadata);
    }

    public function test_only_open_postings_own_clean_files_and_young_people_can_apply(): void
    {
        [$user, $cv] = $this->applicant();
        [$other, $othersCv] = $this->applicant();
        $this->actingAs($this->owner)->postJson('/api/v1/me/applications', ['posting_id' => $this->posting, 'cv_version_id' => $cv])->assertForbidden();
        $this->apply($user, $othersCv)->assertUnprocessable()->assertJsonValidationErrors('cv_version_id');
        $this->apply($user, $cv, ['document_ids' => [$this->evidence($other)]])->assertUnprocessable()->assertJsonValidationErrors('document_ids');
        $pending = $this->document($user, ['purpose' => 'evidence']);
        $this->apply($user, $cv, ['document_ids' => [$pending->id]])->assertUnprocessable()->assertJsonValidationErrors('document_ids');
        $this->apply($user, $cv, ['answers' => ['a', 'b', 'c']])->assertUnprocessable()->assertJsonValidationErrors('answers');
        $this->apply($user, $cv, ['cover_note' => str_repeat('a', 3001)])->assertUnprocessable()->assertJsonValidationErrors('cover_note');

        $draft = $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/postings", ['type' => 'job', 'title' => 'Draft role'])->json('data.id');
        $this->actingAs($user)->postJson('/api/v1/me/applications', ['posting_id' => $draft, 'cv_version_id' => $cv])->assertNotFound();
        $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$this->posting}/close")->assertOk();
        $this->apply($user, $cv)->assertNotFound();
        $this->assertSame(0, Application::count());
    }

    public function test_the_organisation_reviews_moves_the_status_and_keeps_internal_notes(): void
    {
        [$user, $cv] = $this->applicant();
        $id = $this->apply($user, $cv, ['cover_note' => 'Hello'])->assertCreated()->json('data.id');

        $list = $this->actingAs($this->owner)->getJson($this->employerUrl())->assertOk()->json();
        $this->assertSame([[$id, $user->full_name, 'submitted']], array_map(fn ($a) => [$a['id'], $a['name'], $a['status']], $list['data']));
        $detail = $this->actingAs($this->owner)->getJson($this->employerUrl("/{$id}"))->assertOk()->json('data');
        $this->assertSame(['Hello', true, ['under_review', 'shortlisted', 'unsuccessful']], [$detail['cover_note'], $detail['profile']['self_declared'], $detail['moves']]);

        $move = fn (string $to) => $this->actingAs($this->owner)->postJson($this->employerUrl("/{$id}/status"), ['status' => $to]);
        $move('selected')->assertStatus(409);
        $move('withdrawn')->assertUnprocessable();
        $move('under_review')->assertOk();
        $move('shortlisted')->assertOk();
        $this->actingAs($this->owner)->postJson($this->employerUrl("/{$id}/notes"), ['body' => 'Strong practical experience.'])->assertCreated()
            ->assertJsonPath('data.notes.0.body', 'Strong practical experience.');
        $move('selected')->assertOk()->assertJsonPath('data.moves', []);
        $move('unsuccessful')->assertStatus(409);

        $mine = $this->actingAs($user)->getJson("/api/v1/me/applications/{$id}")->assertOk()->json('data');
        $this->assertSame(['selected', false], [$mine['status'], $mine['can_withdraw']]);
        $this->assertSame(['submitted', 'under_review', 'shortlisted', 'selected'], array_column($mine['history'], 'status'));
        $this->assertArrayNotHasKey('notes', $mine, 'Internal notes are never shown to the applicant');
        $this->actingAs($user)->postJson("/api/v1/me/applications/{$id}/withdraw")->assertStatus(409);
        $this->assertSame(3, AuditLog::where('action', 'application.status_changed')->count());
    }

    public function test_recruiters_handle_applications_only_for_their_own_postings_and_outsiders_get_404(): void
    {
        [$user, $cv] = $this->applicant();
        $id = $this->apply($user, $cv)->json('data.id');
        $recruiter = User::factory()->withRoles('employer')->create();
        OrganisationMember::create(['organisation_id' => $this->org, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $this->actingAs($recruiter)->getJson($this->employerUrl())->assertForbidden();
        $this->actingAs($recruiter)->getJson($this->employerUrl("/{$id}"))->assertForbidden();

        $own = $this->publishPosting($recruiter, ['title' => 'Recruiter role']);
        $this->actingAs($recruiter)->getJson("/api/v1/employer/organisations/{$this->org}/postings/{$own}/applications")->assertOk();
        $this->actingAs(User::factory()->withRoles('employer')->create())->getJson($this->employerUrl())->assertNotFound();
        $other = $this->posting;
        $this->posting = $own;
        $this->actingAs($this->owner)->getJson($this->employerUrl("/{$id}"))->assertNotFound(); // the application belongs to another posting
        $this->posting = $other;
    }

    public function test_file_openings_are_signed_session_bound_and_shown_to_the_applicant(): void
    {
        [$user, $cv] = $this->applicant();
        $doc = $this->evidence($user);
        $id = $this->apply($user, $cv, ['document_ids' => [$doc]])->json('data.id');

        $cvLink = $this->actingAs($this->owner)->postJson($this->employerUrl("/{$id}/files"), ['resource' => 'cv'])->assertOk()->json('data.url');
        $response = $this->actingAsFresh($this->owner)->get($cvLink, self::SPA)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $docLink = $this->actingAsFresh($this->owner)->postJson($this->employerUrl("/{$id}/files"), ['resource' => 'document', 'document_id' => $doc])->assertOk()->json('data.url');
        $this->assertSame($this->pdfBytes('certificate.pdf'), $this->actingAsFresh($this->owner)->get($docLink, self::SPA)->assertOk()->streamedContent());
        $this->actingAsFresh(User::factory()->withRoles('employer')->create())->get($docLink, self::SPA)->assertNotFound();
        $this->actingAsFresh($this->owner)->get($docLink.'x', self::SPA)->assertForbidden();

        $views = $this->actingAsFresh($user)->getJson("/api/v1/me/applications/{$id}")->json('data.views');
        $this->assertEqualsCanonicalizing(['cv', 'document'], array_column($views, 'resource'));
        $this->assertSame(['Copperbelt Solar Ltd'], array_values(array_unique(array_column($views, 'organisation'))), 'The organisation, never the person');
        $own = $this->actingAs($user)->postJson("/api/v1/me/applications/{$id}/files", ['resource' => 'document', 'document_id' => $doc])->assertOk()->json('data.url');
        $this->actingAsFresh($user)->get($own, self::SPA)->assertOk();
        $this->assertSame(2, ApplicationView::count(), "The applicant's own downloads are not views");
    }

    public function test_sent_files_cannot_be_deleted_until_the_withdrawn_application_is_deleted(): void
    {
        [$user, $cv] = $this->applicant();
        $doc = $this->evidence($user);
        $id = $this->apply($user, $cv, ['document_ids' => [$doc]])->json('data.id');
        $this->actingAs($user)->deleteJson("/api/v1/me/documents/{$doc}")->assertStatus(409);
        $this->actingAs($user)->deleteJson("/api/v1/me/applications/{$id}")->assertStatus(409);

        $this->actingAs($user)->postJson("/api/v1/me/applications/{$id}/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn')->assertJsonPath('data.can_delete', true);
        $this->actingAs($this->owner)->postJson($this->employerUrl("/{$id}/status"), ['status' => 'under_review'])->assertStatus(409);
        $this->actingAs($user)->deleteJson("/api/v1/me/documents/{$doc}")->assertStatus(409);
        $this->actingAs($user)->deleteJson("/api/v1/me/applications/{$id}")->assertNoContent();
        $this->assertSame(0, Application::count());
        $this->actingAs($user)->deleteJson("/api/v1/me/documents/{$doc}")->assertNoContent();
    }

    public function test_an_uploaded_cv_sent_with_an_application_is_kept(): void
    {
        $user = $this->youth();
        $cv = $this->actingAs($user)->post('/api/v1/me/cvs/upload', ['title' => 'Uploaded CV', 'file' => $this->file('cv.pdf', $this->pdfBytes('cv'))], self::SPA)
            ->assertCreated()->json('data.id');
        $version = CvVersion::where('cv_id', $cv)->sole();
        $id = $this->apply($user, $version->id)->assertCreated()->assertJsonPath('data.cv.source', 'upload')->json('data.id');
        $this->actingAs($user)->deleteJson("/api/v1/me/cvs/{$cv}")->assertStatus(409);
        $this->assertTrue(Document::findOrFail($version->document_id)->isUsable());
        $this->assertSame(Application::findOrFail($id)->cv_document_id, $version->document_id);
    }

    public function test_applications_are_anonymised_twelve_months_after_closing_unless_selected(): void
    {
        [$user, $cv] = $this->applicant();
        [$chosen, $chosenCv] = $this->applicant();
        $doc = $this->evidence($user);
        $plain = $this->apply($user, $cv, ['document_ids' => [$doc], 'cover_note' => 'Hello'])->json('data.id');
        $selected = $this->apply($chosen, $chosenCv)->json('data.id');
        foreach (['under_review', 'shortlisted', 'selected'] as $to) {
            $this->actingAs($this->owner)->postJson($this->employerUrl("/{$selected}/status"), ['status' => $to])->assertOk();
        }
        $this->actingAs($this->owner)->postJson($this->employerUrl("/{$plain}/notes"), ['body' => 'Note'])->assertCreated();
        $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$this->posting}/close")->assertOk();

        Carbon::setTestNow(now()->addMonths(12)->subDay());
        Artisan::call('ytp:applications-anonymise');
        $this->assertNull(Application::findOrFail($plain)->anonymised_at);
        Carbon::setTestNow(now()->addDays(2));
        Artisan::call('ytp:applications-anonymise');
        $gone = Application::findOrFail($plain);
        $this->assertNotNull($gone->anonymised_at);
        $this->assertSame([null, null, null, null], [$gone->user_id, $gone->cover_note, $gone->profile_snapshot, $gone->cv_content]);
        $this->assertSame(0, DB::table('application_documents')->count());
        $this->assertSame(0, DB::table('application_notes')->count());
        $this->assertNull(Application::findOrFail($selected)->anonymised_at, 'Selected applicants are kept');
        $this->actingAs($this->owner)->getJson($this->employerUrl("/{$plain}"))->assertOk()->assertJsonPath('data.profile', null)->assertJsonPath('data.anonymised', true);
        $this->actingAs($user)->deleteJson("/api/v1/me/documents/{$doc}")->assertNoContent();
        Carbon::setTestNow();
    }

    public function test_applying_works_just_after_midnight_in_lusaka_when_utc_is_still_the_day_before(): void
    {
        // 01:30 in Lusaka on 11 January is 23:30 UTC on 10 January: a posting opening "today" is open.
        Carbon::setTestNow(Carbon::parse('2027-01-10 23:30:00', 'UTC'));
        $posting = $this->publishPosting($this->owner, ['title' => 'Night shift guard']);
        $this->assertSame('2027-01-11', Posting::findOrFail($posting)->opens_on->toDateString());
        [$user, $cv] = $this->applicant();
        $this->actingAs($user)->postJson('/api/v1/me/applications', ['posting_id' => $posting, 'cv_version_id' => $cv])->assertCreated();
        Carbon::setTestNow();
    }

    public function test_deleting_the_account_removes_its_applications(): void
    {
        [$user, $cv] = $this->applicant();
        $this->apply($user, $cv, ['document_ids' => [$this->evidence($user)]])->assertCreated();
        app(AccountDeletionService::class)->delete($user);
        $this->assertSame(0, Application::count());
        $this->assertSame(1, AuditLog::where('action', 'identity.account_deleted')->sole()->metadata['applications_deleted']);
    }
}
