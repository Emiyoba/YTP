<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Talent\Models\Province;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Documents\DocumentsTestCase;

/** M3.5 database guards (migration 900500): they hold even if the API is bypassed. */
class ApplicationDatabaseGuardTest extends DocumentsTestCase
{
    private string $posting;

    protected function setUp(): void
    {
        parent::setUp();
        $owner = User::factory()->withRoles('employer')->create();
        $org = Organisation::create(['name' => 'Guard Ltd', 'type' => 'company', 'contact_email' => 'a@example.org']);
        OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear()]);
        $this->posting = (string) Str::uuid();
        DB::table('postings')->insert([
            'id' => $this->posting, 'organisation_id' => $org->id, 'type' => 'job', 'title' => 'Technician', 'status' => 'draft', 'questions' => '[]',
            'description' => 'D', 'responsibilities' => 'R', 'requirements' => 'Q', 'experience_level' => 'entry', 'work_arrangement' => 'on_site',
            'province_id' => Province::value('id'), 'employment_type' => 'full_time', 'openings' => 1, 'closes_at' => now()->addDays(10),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('postings')->where('id', $this->posting)->update(['status' => 'published', 'published_at' => now(), 'no_fees_confirmed_at' => now()]);
    }

    private function insert(User $user, array $extra = []): string
    {
        $id = (string) Str::uuid();
        DB::table('applications')->insert($extra + [
            'id' => $id, 'posting_id' => $this->posting, 'user_id' => $user->id, 'status' => 'submitted', 'cv_source' => 'builder',
            'cv_content' => '{"name":"A"}', 'cover_note' => 'Hello', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function refused(callable $statement, string $message): void
    {
        try {
            DB::transaction($statement);
            $this->fail("Allowed, expected: {$message}");
        } catch (QueryException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public function test_applications_only_while_open_once_per_person_and_never_changed(): void
    {
        $user = User::factory()->withRoles('youth')->create();
        $this->refused(fn () => $this->insert($user, ['status' => 'shortlisted']), 'A new application starts as submitted');
        $this->refused(fn () => $this->insert($user, ['cv_content' => null]), 'applications_cv_check');
        $id = $this->insert($user);
        $this->refused(fn () => $this->insert($user), 'applications_posting_id_user_id_unique');
        $this->refused(fn () => DB::table('applications')->where('id', $id)->update(['cover_note' => 'Edited']), 'A sent application cannot be changed');
        $this->refused(fn () => DB::table('applications')->where('id', $id)->update(['status' => 'selected', 'decided_at' => now()]), 'cannot move from submitted to selected');
        $this->refused(fn () => DB::table('applications')->where('id', $id)->update(['status' => 'withdrawn']), 'applications_withdrawn_check');
        DB::table('applications')->where('id', $id)->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);
        $this->refused(fn () => DB::table('applications')->where('id', $id)->update(['status' => 'under_review', 'withdrawn_at' => null]), 'cannot move from withdrawn');

        DB::table('postings')->where('id', $this->posting)->update(['status' => 'closed', 'closed_at' => now(), 'closed_reason' => 'by_hand']);
        $this->refused(fn () => $this->insert(User::factory()->withRoles('youth')->create()), 'accepted only while the posting is open');
    }

    public function test_anonymisation_only_clears_and_is_final(): void
    {
        $user = User::factory()->withRoles('youth')->create();
        $id = $this->insert($user);
        $this->refused(fn () => DB::table('applications')->where('id', $id)->update(['anonymised_at' => now()]), 'Anonymisation must clear the personal content');
        DB::table('applications')->where('id', $id)->update(['anonymised_at' => now(), 'user_id' => null, 'cv_content' => null, 'cover_note' => null]);
        $this->refused(fn () => DB::table('applications')->where('id', $id)->update(['anonymised_at' => null]), 'Anonymisation cannot be undone');
    }

    public function test_documents_are_the_applicants_clean_ones_and_stay_while_sent(): void
    {
        $user = User::factory()->withRoles('youth')->create();
        $id = $this->insert($user);
        $mine = $this->document($user, ['scan_status' => 'clean', 'scanned_at' => now()]);
        $pending = $this->document($user);
        $theirs = $this->document(User::factory()->create(), ['scan_status' => 'clean', 'scanned_at' => now()]);
        $attach = fn (string $doc) => DB::table('application_documents')->insert(['id' => (string) Str::uuid(), 'application_id' => $id, 'document_id' => $doc]);
        $this->refused(fn () => $attach($pending->id), "Only the applicant's clean documents");
        $this->refused(fn () => $attach($theirs->id), "Only the applicant's clean documents");
        $attach($mine->id);
        $this->refused(fn () => DB::table('documents')->where('id', $mine->id)->update(['deleted_at' => now(), 'storage_key' => null]), 'sent with an application');

        DB::table('applications')->where('id', $id)->update(['status' => 'under_review']);
        $this->refused(fn () => $attach($this->document($user, ['scan_status' => 'clean', 'scanned_at' => now()])->id), "Only the applicant's clean documents");
    }

    public function test_history_and_views_are_append_only(): void
    {
        $user = User::factory()->withRoles('youth')->create();
        $id = $this->insert($user);
        $event = (string) Str::uuid();
        DB::table('application_events')->insert(['id' => $event, 'application_id' => $id, 'to_status' => 'submitted', 'actor_kind' => 'applicant', 'actor_id' => $user->id]);
        $this->refused(fn () => DB::table('application_events')->where('id', $event)->update(['to_status' => 'selected']), 'Application history cannot change');
        $this->refused(fn () => DB::table('application_events')->where('id', $event)->delete(), 'Application history is kept');
        DB::table('applications')->where('id', $id)->delete();
        $this->assertSame(0, DB::table('application_events')->count());
    }
}
