<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\PostingRevision;
use App\Modules\Talent\Models\Province;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Documents\DocumentsTestCase;

/** M3.3 database guards (migration 900300): they hold even if the API is bypassed. */
class PostingDatabaseGuardTest extends DocumentsTestCase
{
    private function organisation(bool $verified = true): string
    {
        $owner = User::factory()->withRoles('employer')->create();
        $organisation = Organisation::create(['name' => 'Guard Ltd', 'type' => 'company', 'contact_email' => 'a@example.org']);
        OrganisationMember::create(['organisation_id' => $organisation->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        if ($verified) {
            DB::table('organisations')->where('id', $organisation->id)->update(['verification_status' => 'pending']);
            DB::table('organisations')->where('id', $organisation->id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear()]);
        }

        return $organisation->id;
    }

    private function insert(string $org, array $extra = []): string
    {
        $id = (string) Str::uuid();
        DB::table('postings')->insert($extra + [
            'id' => $id, 'organisation_id' => $org, 'type' => 'job', 'title' => 'Technician', 'status' => 'draft', 'questions' => '[]',
            'description' => 'Install.', 'responsibilities' => 'Install.', 'requirements' => 'Certificate.', 'experience_level' => 'entry',
            'work_arrangement' => 'on_site', 'province_id' => Province::value('id'), 'employment_type' => 'full_time', 'openings' => 1,
            'closes_at' => now()->addDays(10), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function publishRow(string $id, array $extra = []): void
    {
        DB::table('postings')->where('id', $id)->update($extra + ['status' => 'published', 'published_at' => now(), 'no_fees_confirmed_at' => now()]);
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

    public function test_publishing_needs_a_verified_organisation_a_complete_posting_and_the_no_fees_confirmation(): void
    {
        $unverified = $this->insert($this->organisation(verified: false));
        $this->refused(fn () => $this->publishRow($unverified), 'Only a verified organisation can publish');

        $org = $this->organisation();
        $this->refused(fn () => $this->insert($org, ['status' => 'published']), 'A new posting starts as a draft');
        $this->refused(fn () => $this->publishRow($this->insert($org), ['no_fees_confirmed_at' => null]), 'must be complete');
        $this->refused(fn () => $this->publishRow($this->insert($org, ['description' => null])), 'must be complete');
        $this->refused(fn () => $this->publishRow($this->insert($org, ['province_id' => null])), 'must be complete');
        $this->publishRow($this->insert($org, ['province_id' => null, 'work_arrangement' => 'remote']));
        $this->refused(fn () => $this->publishRow($this->insert($org, ['type' => 'internship'])), 'must be complete');
        $this->refused(fn () => $this->publishRow($this->insert($org, ['type' => 'internship', 'duration_weeks' => 12, 'is_paid' => true,
            'supervisor_role' => 'Engineer', 'learning_objectives' => 'Learn.', 'counts_as_attachment' => false])), 'must be complete');
        $this->refused(fn () => $this->publishRow($this->insert($org, ['closes_at' => now()->subMinute()])), 'must be complete');
    }

    public function test_status_changes_type_dates_and_frozen_content(): void
    {
        $org = $this->organisation();
        $id = $this->insert($org);
        $this->refused(fn () => DB::table('postings')->where('id', $id)->update(['status' => 'closed']), 'cannot move from draft to closed');
        $this->publishRow($id);
        $this->refused(fn () => DB::table('postings')->where('id', $id)->update(['type' => 'internship']), 'type of a published posting cannot change');
        $this->refused(fn () => DB::table('postings')->where('id', $id)->update(['closes_at' => now()->subDay()]), 'closing date must be in the future');
        $this->refused(fn () => DB::table('postings')->where('id', $id)->update(['status' => 'draft']), 'cannot move from published to draft');
        $this->refused(fn () => DB::table('postings')->where('id', $id)->delete(), 'Only a draft posting can be deleted');

        DB::table('postings')->where('id', $id)->update(['status' => 'closed', 'closed_at' => now(), 'closed_reason' => 'by_hand']);
        $this->refused(fn () => DB::table('postings')->where('id', $id)->update(['title' => 'Changed']), 'A closed posting cannot be changed');
        $this->refused(fn () => DB::table('posting_skills')->insert(['id' => (string) Str::uuid(), 'posting_id' => $id, 'custom_name' => 'Wiring', 'custom_key' => 'wiring', 'created_at' => now(), 'updated_at' => now()]),
            'A closed posting cannot be changed');
        DB::table('postings')->where('id', $id)->update(['status' => 'archived', 'archived_at' => now()]);
        $this->refused(fn () => DB::table('postings')->where('id', $id)->update(['status' => 'published']), 'cannot move from archived to published');

        DB::table('organisations')->where('id', $org)->delete();
        $this->assertSame(0, DB::table('postings')->count(), 'Postings go with their organisation');
    }

    public function test_field_checks_and_append_only_revisions(): void
    {
        $org = $this->organisation();
        $this->refused(fn () => $this->insert($org, ['pay_min' => 5000]), 'postings_pay_check');
        $this->refused(fn () => $this->insert($org, ['pay_min' => 5000, 'pay_max' => 4000, 'pay_period' => 'month']), 'postings_pay_check');
        $this->refused(fn () => $this->insert($org, ['is_paid' => false, 'pay_min' => 100, 'pay_period' => 'month']), 'postings_unpaid_check');
        $this->refused(fn () => $this->insert($org, ['questions' => json_encode(['a', 'b', 'c', 'd', 'e', 'f'])]), 'postings_questions_check');
        $this->refused(fn () => $this->insert($org, ['openings' => 0]), 'postings_openings_check');
        $this->refused(fn () => $this->insert($org, ['work_arrangement' => 'mars']), 'postings_work_arrangement_check');

        $id = $this->insert($org);
        $this->refused(fn () => DB::table('posting_skills')->insert(['id' => (string) Str::uuid(), 'posting_id' => $id, 'created_at' => now(), 'updated_at' => now()]), 'posting_skills_one_kind_check');
        $revision = PostingRevision::create(['posting_id' => $id, 'changes' => ['pay_max' => ['from' => 1, 'to' => 2]]]);
        $this->refused(fn () => DB::table('posting_revisions')->where('id', $revision->id)->update(['changes' => '{}']), 'Posting revisions cannot change');
        $this->refused(fn () => DB::table('posting_revisions')->where('id', $revision->id)->delete(), 'Posting revisions are kept');
        DB::table('postings')->where('id', $id)->delete();
        $this->assertSame(0, PostingRevision::count());
    }
}
