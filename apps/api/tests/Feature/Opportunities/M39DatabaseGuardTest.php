<?php

namespace Tests\Feature\Opportunities;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M3.9 database guards (migrations 900910, 900920, 900930): they hold even if the API is bypassed. */
class M39DatabaseGuardTest extends M39TestCase
{
    private function refused(callable $statement, string $message): void
    {
        try {
            DB::transaction($statement);
            $this->fail("Allowed, expected: {$message}");
        } catch (QueryException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    private function search(string $userId, bool $alerts, string $name = 'S'): void
    {
        DB::table('saved_searches')->insert(['id' => (string) Str::uuid(), 'user_id' => $userId, 'name' => $name, 'filters' => '{}',
            'alerts_enabled' => $alerts, 'alerts_since' => $alerts ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_saved_search_limits_and_deliveries_hold_in_the_database(): void
    {
        $user = $this->youth();
        for ($i = 0; $i < 5; $i++) {
            $this->search($user->id, true);
        }
        $this->refused(fn () => $this->search($user->id, true), 'At most 5 saved searches with alerts.');
        for ($i = 0; $i < 5; $i++) {
            $this->search($user->id, false);
        }
        $this->refused(fn () => $this->search($user->id, false), 'At most 10 saved searches.');
        $quiet = DB::table('saved_searches')->where('user_id', $user->id)->where('alerts_enabled', false)->value('id');
        $this->refused(fn () => DB::table('saved_searches')->where('id', $quiet)->update(['alerts_enabled' => true, 'alerts_since' => now()]), 'At most 5 saved searches with alerts.');
        $this->refused(fn () => DB::table('saved_searches')->where('id', $quiet)->update(['user_id' => $this->youth()->id]), 'belongs to one person');
        $this->refused(fn () => DB::table('saved_searches')->where('id', $quiet)->update(['filters' => '[]']), 'saved_searches_filters_check');
        $this->refused(fn () => DB::table('saved_searches')->where('id', $quiet)->update(['alerts_enabled' => true, 'alerts_since' => null]), 'saved_searches');

        $search = DB::table('saved_searches')->where('user_id', $user->id)->where('alerts_enabled', true)->value('id');
        DB::table('job_alert_deliveries')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'posting_id' => $this->posting, 'saved_search_id' => $search, 'created_at' => now()]);
        $this->refused(fn () => DB::table('job_alert_deliveries')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'posting_id' => $this->posting, 'created_at' => now()]), 'job_alert_deliveries_user_id_posting_id_unique');
        $this->refused(fn () => DB::table('job_alert_deliveries')->update(['created_at' => now()->subDay()]), 'Job alert deliveries cannot change.');
        // Deleting the saved search only clears the pointer.
        DB::table('saved_searches')->where('id', $search)->delete();
        $this->assertNull(DB::table('job_alert_deliveries')->value('saved_search_id'));
    }

    public function test_the_posting_guard_allows_exactly_one_reopening_of_a_posting_closed_by_hand(): void
    {
        $id = $this->posting;
        $reopen = fn (array $extra = []) => DB::table('postings')->where('id', $id)->update($extra + [
            'status' => 'published', 'closes_at' => now()->addDays(20), 'closed_at' => null, 'closed_reason' => null, 'reopened_at' => now(), 'reopen_count' => 1,
        ]);
        $deadline = $this->publishPosting($this->owner, ['title' => 'Deadline']);
        DB::table('postings')->where('id', $deadline)->update(['status' => 'closed', 'closed_at' => now(), 'closed_reason' => 'deadline']);
        $this->refused(fn () => DB::table('postings')->where('id', $deadline)->update(['status' => 'published', 'closes_at' => now()->addDays(20),
            'closed_at' => null, 'closed_reason' => null, 'reopened_at' => now(), 'reopen_count' => 1]), 'Only a posting closed early can be reopened');
        DB::table('postings')->where('id', $id)->update(['status' => 'closed', 'closed_at' => now(), 'closed_reason' => 'by_hand']);
        $this->refused(fn () => $reopen(['closes_at' => now()->subDay()]), 'Only a posting closed early can be reopened');
        $this->refused(fn () => $reopen(['closes_at' => now()->addDays(200)]), 'Only a posting closed early can be reopened');
        $this->refused(fn () => $reopen(['title' => 'Something else']), 'Reopening changes only the closing date.');
        $this->refused(fn () => $reopen(['reopen_count' => 0, 'reopened_at' => null]), 'Only a posting closed early can be reopened');
        DB::table('organisations')->where('id', $this->org)->update(['suspended_at' => now()]);
        $this->refused(fn () => $reopen(), 'Only a verified organisation can reopen a posting.');
        DB::table('organisations')->where('id', $this->org)->update(['suspended_at' => null]);

        $reopen();
        $this->assertSame('published', DB::table('postings')->where('id', $id)->value('status'));
        $this->refused(fn () => DB::table('postings')->where('id', $id)->update(['reopen_count' => 0, 'reopened_at' => null]), 'A posting is reopened only from closed.');
        DB::table('postings')->where('id', $id)->update(['status' => 'closed', 'closed_at' => now(), 'closed_reason' => 'by_hand']);
        $this->refused(fn () => $reopen(['reopen_count' => 1]), 'Only a posting closed early can be reopened');
        $this->refused(fn () => DB::table('postings')->where('id', $id)->update(['title' => 'Frozen']), 'A closed posting cannot be changed.');

        // A closed posting stays closed after 30 days.
        $other = $this->publishPosting($this->owner, ['title' => 'Other']);
        DB::table('postings')->where('id', $other)->update(['status' => 'closed', 'closed_at' => now()->subDays(31), 'closed_reason' => 'by_hand']);
        $this->refused(fn () => DB::table('postings')->where('id', $other)->update(['status' => 'published', 'closes_at' => now()->addDays(5), 'closed_at' => null, 'closed_reason' => null, 'reopened_at' => now(), 'reopen_count' => 1]),
            'Only a posting closed early can be reopened');
    }

    public function test_interview_rules_hold_in_the_database(): void
    {
        [$applicant, $application] = $this->applied();
        $row = fn (array $extra = []) => $extra + ['id' => (string) Str::uuid(), 'application_id' => $application, 'starts_at' => now()->addDays(3),
            'duration_minutes' => 30, 'mode' => 'phone', 'status' => 'proposed', 'created_at' => now(), 'updated_at' => now()];
        $this->refused(fn () => DB::table('interviews')->insert($row()), 'Interviews are only for shortlisted applications.');
        DB::table('applications')->where('id', $application)->update(['status' => 'shortlisted']);

        $this->refused(fn () => DB::table('interviews')->insert($row(['starts_at' => now()->subHour()])), 'must be in the future');
        $this->refused(fn () => DB::table('interviews')->insert($row(['duration_minutes' => 300])), 'interviews_duration_check');
        $this->refused(fn () => DB::table('interviews')->insert($row(['mode' => 'video', 'video_link' => 'http://x.example'])), 'interviews_mode_check');
        $this->refused(fn () => DB::table('interviews')->insert($row(['mode' => 'in_person'])), 'interviews_mode_check');
        $this->refused(fn () => DB::table('interviews')->insert($row(['status' => 'accepted', 'responded_at' => now()])), 'An interview starts as a proposal.');

        $first = $row();
        DB::table('interviews')->insert($first);
        $this->refused(fn () => DB::table('interviews')->insert($row()), 'interviews_one_open');
        $this->refused(fn () => DB::table('interviews')->where('id', $first['id'])->update(['starts_at' => now()->addDays(4)]), 'cannot be changed');
        $this->refused(fn () => DB::table('interviews')->where('id', $first['id'])->update(['status' => 'change_requested', 'responded_at' => now()]), 'interviews_answer_check');
        DB::table('interviews')->where('id', $first['id'])->update(['status' => 'cancelled', 'cancelled_by' => 'organisation', 'cancel_reason' => 'Filled.', 'closed_at' => now()]);
        $this->refused(fn () => DB::table('interviews')->where('id', $first['id'])->update(['status' => 'proposed', 'cancelled_by' => null, 'cancel_reason' => null, 'closed_at' => null]), 'cannot move from cancelled to proposed');
        $this->refused(fn () => DB::table('interviews')->where('id', $first['id'])->update(['cancel_reason' => 'Changed.']), 'recorded once');

        // Interviews go with the application.
        DB::table('interviews')->insert($row());
        $this->actingAs($applicant)->postJson("/api/v1/me/applications/{$application}/withdraw")->assertOk();
        $this->actingAs($applicant)->deleteJson("/api/v1/me/applications/{$application}")->assertNoContent();
        $this->assertSame(0, DB::table('interviews')->count());
    }
}
