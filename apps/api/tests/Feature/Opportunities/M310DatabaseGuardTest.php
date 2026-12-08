<?php

namespace Tests\Feature\Opportunities;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M3.10 database guards (migration 901010): they hold even if the API is bypassed. */
class M310DatabaseGuardTest extends M39TestCase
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

    public function test_choices_are_limited_to_the_listed_values(): void
    {
        $user = $this->youth();
        DB::table('job_alert_preferences')->insert(['user_id' => $user->id, 'email_enabled' => true, 'unsubscribe_token' => Str::random(48), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('instant', DB::table('job_alert_preferences')->where('user_id', $user->id)->value('frequency'));
        $this->assertFalse((bool) DB::table('job_alert_preferences')->where('user_id', $user->id)->value('recommendations_email'));
        $this->refused(fn () => DB::table('job_alert_preferences')->where('user_id', $user->id)->update(['frequency' => 'hourly']), 'job_alert_preferences_frequency_check');
        $this->refused(fn () => DB::table('employer_notice_preferences')->insert(['user_id' => $this->owner->id, 'organisation_id' => $this->org, 'mode' => 'weekly']),
            'employer_notice_preferences_mode_check');
    }

    public function test_deliveries_are_a_record_except_for_the_held_back_email(): void
    {
        $user = $this->youth();
        $row = fn (array $extra) => DB::table('job_alert_deliveries')->insert($extra + ['id' => (string) Str::uuid(), 'user_id' => $user->id, 'posting_id' => $this->posting, 'created_at' => now()]);
        $this->refused(fn () => $row(['source' => 'gossip']), 'job_alert_deliveries_source_check');
        $this->refused(fn () => $row(['emailed' => true, 'email_pending' => true]), 'job_alert_deliveries_pending_check');
        $search = (string) Str::uuid();
        DB::table('saved_searches')->insert(['id' => $search, 'user_id' => $user->id, 'name' => 'S', 'filters' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $this->refused(fn () => $row(['source' => 'recommendation', 'saved_search_id' => $search]), 'job_alert_deliveries_search_check');

        $row(['source' => 'recommendation', 'channel' => 'instant', 'email_pending' => true]);
        $id = DB::table('job_alert_deliveries')->where('user_id', $user->id)->value('id');
        $this->refused(fn () => DB::table('job_alert_deliveries')->where('id', $id)->update(['source' => 'alert']), 'Job alert deliveries cannot change.');
        $this->refused(fn () => DB::table('job_alert_deliveries')->where('id', $id)->update(['email_pending' => false]), 'Job alert deliveries cannot change.');
        // Sending the held-back email is the one change allowed, and only once.
        DB::table('job_alert_deliveries')->where('id', $id)->update(['email_pending' => false, 'emailed' => true]);
        $this->refused(fn () => DB::table('job_alert_deliveries')->where('id', $id)->update(['emailed' => false]), 'Job alert deliveries cannot change.');
    }

    public function test_an_application_email_batch_only_grows_until_it_is_sent_once(): void
    {
        $id = (string) Str::uuid();
        $insert = fn (array $extra) => DB::table('application_email_batches')->insert($extra + ['id' => $id, 'user_id' => $this->owner->id, 'posting_id' => $this->posting,
            'window_starts_at' => now(), 'window_ends_at' => now()->addHour(), 'applications' => 0, 'created_at' => now()]);
        $this->refused(fn () => $insert(['window_ends_at' => now()->addHours(3)]), 'application_email_batches_window_check');
        $insert([]);
        DB::table('application_email_batches')->where('id', $id)->update(['applications' => 2]);
        $this->refused(fn () => DB::table('application_email_batches')->where('id', $id)->update(['applications' => 1]), 'only grows until it is sent once');
        $this->refused(fn () => DB::table('application_email_batches')->where('id', $id)->update(['window_ends_at' => now()->addMinutes(90)]), 'only grows until it is sent once');
        DB::table('application_email_batches')->where('id', $id)->update(['sent_at' => now()]);
        $this->refused(fn () => DB::table('application_email_batches')->where('id', $id)->update(['applications' => 3]), 'only grows until it is sent once');
        // One batch per person, posting and hour.
        $this->refused(fn () => DB::table('application_email_batches')->insert(['id' => (string) Str::uuid(), 'user_id' => $this->owner->id, 'posting_id' => $this->posting,
            'window_starts_at' => DB::table('application_email_batches')->where('id', $id)->value('window_starts_at'), 'window_ends_at' => now()->addHour(), 'created_at' => now()]),
            'application_email_batches_one_per_hour');
    }
}
