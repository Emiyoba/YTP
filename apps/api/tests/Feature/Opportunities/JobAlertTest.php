<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Opportunities\Models\JobAlertPreference;
use App\Modules\Opportunities\Models\SavedSearch;
use App\Modules\Opportunities\Notifications\JobAlertNotice;
use App\Modules\Talent\Models\Province;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * M3.9.1 (M3_9_PLAN §2A, D-128 J1–J4): saved searches and the daily job alerts.
 */
class JobAlertTest extends M39TestCase
{
    private function save(User $user, array $filters, bool $alerts = true, string $name = 'Solar jobs')
    {
        // These tests cover the 07:30 round, which since M3.10 (D-134 T3) is for people who choose
        // "once a day"; straight-away alerts are covered by InstantAlertTest.
        JobAlertPreference::for($user->id)->forceFill(['frequency' => JobAlertPreference::DAILY])->save();

        return $this->actingAs($user)->postJson('/api/v1/me/saved-searches', ['name' => $name, 'filters' => $filters, 'alerts_enabled' => $alerts]);
    }

    private function round(): void
    {
        Artisan::call('ytp:job-alerts');
    }

    /** Postings published before the alert was turned on are not new to the person. */
    private function later(): void
    {
        $this->travel(1)->minutes();
    }

    public function test_a_young_person_saves_searches_within_the_limits(): void
    {
        $user = $this->youth();
        $this->save($user, ['q' => 'solar', 'type' => 'job', 'remote' => false], false)->assertCreated()
            ->assertJsonPath('data.name', 'Solar jobs')->assertJsonPath('data.filters', ['q' => 'solar', 'type' => 'job'])
            ->assertJsonPath('data.alerts_enabled', false)->assertJsonPath('data.alerts_since', null);

        // Only the public search's filters are kept, and each is checked.
        $this->save($user, ['sort' => 'newest'])->assertUnprocessable()->assertJsonValidationErrors('filters');
        $this->save($user, ['type' => 'gig'])->assertUnprocessable()->assertJsonValidationErrors('filters.type');
        $this->save($user, ['province' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('filters.province');
        $this->save($user, [], name: '   ')->assertUnprocessable()->assertJsonValidationErrors('name');

        // J4: 5 with alerts, 10 in all.
        for ($i = 0; $i < 5; $i++) {
            $this->save($user, ['q' => "word{$i}"], true, "Search {$i}")->assertCreated();
        }
        $this->save($user, ['q' => 'more'], true)->assertUnprocessable()->assertJsonValidationErrors('alerts_enabled');
        for ($i = 0; $i < 4; $i++) {
            $this->save($user, ['q' => "quiet{$i}"], false, "Quiet {$i}")->assertCreated();
        }
        $this->save($user, ['q' => 'eleven'], false)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($user)->getJson('/api/v1/me/saved-searches')->assertOk()->assertJsonCount(10, 'data')
            ->assertJsonPath('email_enabled', true)->assertJsonPath('limits', ['saved' => 10, 'alerts' => 5, 'emails_per_day' => 10]);

        // Turning alerts on for a sixth is refused; renaming works.
        $quiet = SavedSearch::where('user_id', $user->id)->where('alerts_enabled', false)->value('id');
        $this->actingAs($user)->patchJson("/api/v1/me/saved-searches/{$quiet}", ['alerts_enabled' => true])->assertUnprocessable();
        $this->actingAs($user)->patchJson("/api/v1/me/saved-searches/{$quiet}", ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.name', 'Renamed');

        // Each person sees and changes only their own.
        $other = $this->youth();
        $this->actingAs($other)->getJson('/api/v1/me/saved-searches')->assertJsonCount(0, 'data');
        $this->actingAs($other)->patchJson("/api/v1/me/saved-searches/{$quiet}", ['name' => 'Mine'])->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/v1/me/saved-searches/{$quiet}")->assertNotFound();
        $this->actingAs($user)->deleteJson("/api/v1/me/saved-searches/{$quiet}")->assertNoContent();
        $this->assertSame(9, SavedSearch::where('user_id', $user->id)->count());

        // Employers without the young person's permission cannot use them.
        $this->actingAs($this->owner)->getJson('/api/v1/me/saved-searches')->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['action' => 'job_alerts.search_saved']);
    }

    public function test_the_daily_round_sends_one_notice_with_the_new_matches_only(): void
    {
        $user = $this->youth();
        $this->save($user, ['q' => 'solar'])->assertCreated();
        $this->save($user, ['type' => 'internship'], true, 'Internships')->assertCreated();
        $this->later();

        $solar = $this->publishPosting($this->owner, ['title' => 'Solar installer']);
        $wind = $this->publishPosting($this->owner, ['title' => 'Wind engineer', 'description' => 'Turbines.', 'responsibilities' => 'Maintain turbines.', 'requirements' => 'A degree.']);
        $hidden = $this->publishPosting($this->owner, ['title' => 'Solar cleaner']);
        DB::table('postings')->where('id', $hidden)->update(['moderation_status' => 'hidden']);

        Notification::fake();
        $this->round();
        Notification::assertSentToTimes($user, JobAlertNotice::class, 1);
        $sent = null;
        Notification::assertSentTo($user, JobAlertNotice::class, function (JobAlertNotice $n, array $channels) use (&$sent) {
            $sent = [$n, $channels];

            return true;
        });
        [$notice, $channels] = $sent;
        $text = implode("\n", $notice->lines);
        $this->assertSame(['mail', 'database'], $channels);
        $this->assertSame(['job_alert', 'talent', 'New opportunity: Solar installer'], [$notice->kind, $notice->workspace, $notice->subject]);
        $this->assertStringContainsString("/opportunities/{$solar}", $text);
        $this->assertStringNotContainsString($wind, $text);
        $this->assertStringNotContainsString($hidden, $text);
        $this->assertStringEndsWith(now('Africa/Lusaka')->toDateString(), $notice->key);
        $this->assertStringContainsString('/job-alerts/unsubscribe?token=', implode(' ', $notice->toMail($user)->outroLines));
        $this->assertDatabaseHas('job_alert_deliveries', ['user_id' => $user->id, 'posting_id' => $solar]);
        $this->assertDatabaseMissing('job_alert_deliveries', ['posting_id' => $hidden]);
    }

    public function test_a_posting_is_alerted_once_and_never_when_saved_or_applied_for(): void
    {
        $user = $this->youth();
        $this->save($user, ['q' => 'solar'])->assertCreated();
        $this->later();
        $first = $this->publishPosting($this->owner, ['title' => 'Solar installer']);
        $saved = $this->publishPosting($this->owner, ['title' => 'Solar designer']);
        $this->actingAs($user)->putJson("/api/v1/me/saved-opportunities/{$saved}")->assertSuccessful();
        // Someone who applied for the new posting before the round, with alerts on from before it.
        [$applicant] = $this->applied($first);
        $this->save($applicant, ['q' => 'installer'])->assertCreated();
        DB::table('saved_searches')->where('user_id', $applicant->id)->update(['alerts_since' => now()->subHour()]);

        $this->round();
        $mine = $this->notices($user, 'talent');
        $this->assertCount(1, $mine);
        $this->assertSame('New opportunity: Solar installer', $mine[0]['title']);
        $this->assertDatabaseMissing('job_alert_deliveries', ['user_id' => $user->id, 'posting_id' => $saved]);
        $this->assertDatabaseMissing('job_alert_deliveries', ['user_id' => $applicant->id, 'posting_id' => $first]);

        // The same day again: nothing more, even with a new match (it waits for tomorrow).
        $next = $this->publishPosting($this->owner, ['title' => 'Solar fitter']);
        $this->round();
        $this->assertCount(1, $this->notices($user, 'talent'));

        // The next day: only the new one; the first is never repeated.
        $this->travel(1)->days();
        $this->round();
        $titles = array_column($this->notices($user, 'talent'), 'title');
        $this->assertSame(['New opportunity: Solar fitter', 'New opportunity: Solar installer'], $titles);
        $this->assertSame(1, DB::table('job_alert_deliveries')->where('user_id', $user->id)->where('posting_id', $first)->count());
        $this->assertSame(1, DB::table('job_alert_deliveries')->where('posting_id', $next)->where('user_id', $user->id)->count());
    }

    public function test_alerts_off_suspended_organisations_and_closed_postings_send_nothing(): void
    {
        $off = $this->youth();
        $this->save($off, ['q' => 'solar'], false)->assertCreated();
        $on = $this->youth();
        $this->save($on, ['q' => 'solar'])->assertCreated();
        $this->later();
        $closed = $this->publishPosting($this->owner, ['title' => 'Solar installer']);
        $this->actingAs($this->owner)->postJson($this->postingUrl($closed).'/close')->assertOk();
        DB::table('organisations')->where('id', $this->org)->update(['suspended_at' => now()]);
        $this->publishPostingAsVisible();

        $this->round();
        $this->assertSame([], $this->notices($off, 'talent'));
        $this->assertSame([], $this->notices($on, 'talent'));
        $this->assertSame(0, DB::table('job_alert_deliveries')->count());
    }

    /** A posting published while the organisation is suspended (inserted as it would have been before the suspension). */
    private function publishPostingAsVisible(): void
    {
        DB::table('organisations')->where('id', $this->org)->update(['suspended_at' => null]);
        $this->publishPosting($this->owner, ['title' => 'Solar fitter']);
        DB::table('organisations')->where('id', $this->org)->update(['suspended_at' => now()]);
    }

    public function test_email_can_be_turned_off_in_settings_or_with_the_one_click_link(): void
    {
        $user = $this->youth();
        $this->save($user, ['q' => 'solar'])->assertCreated();
        $this->later();
        $this->publishPosting($this->owner, ['title' => 'Solar installer']);

        $this->actingAs($user)->putJson('/api/v1/me/job-alerts/email', ['enabled' => false])->assertOk()->assertJsonPath('email_enabled', false);
        Notification::fake();
        $this->round();
        Notification::assertSentTo($user, JobAlertNotice::class, fn (JobAlertNotice $n, array $channels) => $channels === ['database']);

        // On again, then off with the link from the email (no sign-in).
        $this->actingAs($user)->putJson('/api/v1/me/job-alerts/email', ['enabled' => true])->assertOk()->assertJsonPath('email_enabled', true);
        $token = JobAlertPreference::find($user->id)->unsubscribe_token;
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/job-alerts/unsubscribe', ['token' => $token])->assertOk();
        $this->assertFalse(JobAlertPreference::find($user->id)->email_enabled);
        // An unknown token gets the same answer and changes nothing.
        $this->postJson('/api/v1/job-alerts/unsubscribe', ['token' => Str::random(48)])->assertOk();
        $this->postJson('/api/v1/job-alerts/unsubscribe', [])->assertUnprocessable();
        $this->assertDatabaseHas('audit_logs', ['action' => 'job_alerts.email_off']);
    }

    public function test_saved_searches_go_with_the_account_and_appear_in_the_data_download(): void
    {
        $user = $this->youth();
        $this->save($user, ['q' => 'solar', 'province' => Province::where('slug', 'copperbelt')->value('id')])->assertCreated();
        $this->later();
        $this->publishPosting($this->owner, ['title' => 'Solar installer']);
        $this->round();
        $this->assertSame(1, DB::table('job_alert_deliveries')->where('user_id', $user->id)->count());

        $export = $this->actingAs($user)->getJson('/api/v1/me/data-export')->assertOk();
        $this->assertSame('Solar jobs', $export->json('saved_searches.0.name'));
        $this->assertTrue($export->json('job_alert_emails'));

        app(AccountDeletionService::class)->delete($user->fresh());
        foreach (['saved_searches', 'job_alert_deliveries', 'job_alert_preferences'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $user->id)->count(), $table);
        }
    }

    public function test_the_public_sitemap_lists_open_opportunities_and_verified_organisations(): void
    {
        $closed = $this->publishPosting($this->owner, ['title' => 'Solar installer']);
        $this->actingAs($this->owner)->postJson($this->postingUrl($closed).'/close')->assertOk();
        $draft = $this->draftPosting($this->owner);
        $this->app['auth']->forgetGuards();

        $entries = $this->getJson('/api/v1/sitemap-entries')->assertOk();
        $ids = array_column($entries->json('opportunities'), 'id');
        $this->assertContains($this->posting, $ids);
        $this->assertNotContains($closed, $ids);
        $this->assertNotContains($draft, $ids);
        $this->assertSame([$this->org], array_column($entries->json('organisations'), 'id'));
        $this->assertSame(['id', 'updated_at'], array_keys($entries->json('opportunities.0')));

        DB::table('organisations')->where('id', $this->org)->update(['suspended_at' => now()]);
        $this->getJson('/api/v1/sitemap-entries')->assertJsonPath('opportunities', [])->assertJsonPath('organisations', []);
    }
}
