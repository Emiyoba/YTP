<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Opportunities\Models\JobAlertDelivery;
use App\Modules\Opportunities\Models\JobAlertPreference;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Notifications\JobAlertNotice;
use App\Modules\Opportunities\Services\JobAlerts;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\TalentCareerInterest;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Support\TermKey;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;

/**
 * M3.10.2–M3.10.3 (M3_10_PLAN §1, D-134 T3–T6): job alerts straight away, recommendations from the
 * Talent Profile, the daily email limit, and the choices.
 */
class InstantAlertTest extends M39TestCase
{
    private function alertOn(User $user, array $filters = ['q' => 'solar']): void
    {
        $this->actingAs($user)->postJson('/api/v1/me/saved-searches', ['name' => 'Solar jobs', 'filters' => $filters, 'alerts_enabled' => true])->assertCreated();
        // Postings published in the same second as the alert was turned on are not new to the person.
        $this->travel(1)->minutes();
    }

    /** A young person whose profile suits Copperbelt solar jobs. */
    private function candidate(array $openTo = ['jobs'], string $province = 'copperbelt', array $skills = ['Solar installation'], array $interests = []): User
    {
        $user = $this->youth();
        $this->saveProfile($user, ['open_to' => $openTo, 'province_id' => Province::where('slug', $province)->value('id')])->assertSuccessful();
        foreach ($skills as $i => $name) {
            (new TalentSkill)->forceFill(['user_id' => $user->id, 'custom_name' => $name, 'custom_key' => TermKey::of($name), 'proficiency' => 'intermediate', 'position' => $i])->save();
        }
        $profile = TalentProfile::where('user_id', $user->id)->value('id');
        foreach ($interests as $i => $title) {
            (new TalentCareerInterest)->forceFill(['talent_profile_id' => $profile, 'title' => $title, 'position' => $i])->save();
        }

        return $user;
    }

    private function solarPosting(array $overrides = []): string
    {
        return $this->publishPosting($this->owner, $overrides + ['title' => 'Solar installer', 'skills' => [['custom_name' => 'Solar installation']]]);
    }

    private function sentTo(User $user, string $kind): array
    {
        return Notification::sent($user, JobAlertNotice::class)->filter(fn (JobAlertNotice $n) => $n->kind === $kind)
            ->map(fn (JobAlertNotice $n) => ['subject' => $n->subject, 'channels' => $n->via($user)])->values()->all();
    }

    public function test_a_saved_search_alert_arrives_straight_away_in_ytp_and_by_email_once(): void
    {
        Notification::fake();
        $user = $this->youth();
        $this->alertOn($user);
        $posting = $this->solarPosting();

        $this->assertSame([['subject' => 'New opportunity: Solar installer', 'channels' => ['mail', 'database']]], $this->sentTo($user, 'job_alert'));
        $this->assertDatabaseHas('job_alert_deliveries', ['user_id' => $user->id, 'posting_id' => $posting, 'source' => 'alert', 'channel' => 'instant', 'emailed' => true]);
        $this->assertDatabaseHas('opportunity_match_runs', ['posting_id' => $posting, 'alerted' => 1]);

        // Never again: the sweep, the job again, and the daily round.
        Artisan::call('ytp:opportunity-matches');
        app(JobAlerts::class)->instant(Posting::find($posting));
        Artisan::call('ytp:job-alerts');
        $this->assertCount(1, Notification::sent($user, JobAlertNotice::class));

        // Email off: still in YTP.
        $this->actingAs($user)->putJson('/api/v1/me/job-alerts/preferences', ['email_enabled' => false])->assertOk()->assertJsonPath('preferences.email_enabled', false);
        $this->solarPosting(['title' => 'Solar technician two']);
        $this->assertSame(['database'], $this->sentTo($user, 'job_alert')[1]['channels']);
    }

    public function test_people_who_choose_once_a_day_get_the_morning_round_instead(): void
    {
        Notification::fake();
        $user = $this->youth();
        $this->actingAs($user)->putJson('/api/v1/me/job-alerts/preferences', ['frequency' => 'daily'])->assertOk()->assertJsonPath('preferences.frequency', 'daily');
        $this->actingAs($user)->putJson('/api/v1/me/job-alerts/preferences', ['frequency' => 'hourly'])->assertUnprocessable();
        $this->alertOn($user);
        $this->solarPosting();
        $this->assertSame([], $this->sentTo($user, 'job_alert'));

        Artisan::call('ytp:job-alerts');
        $this->assertSame([['subject' => 'New opportunity: Solar installer', 'channels' => ['mail', 'database']]], $this->sentTo($user, 'job_alert'));
        $this->assertDatabaseHas('job_alert_deliveries', ['user_id' => $user->id, 'channel' => 'daily']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'job_alerts.preferences_changed']);
    }

    public function test_at_most_ten_emails_a_day_and_the_rest_are_emailed_together_the_next_morning(): void
    {
        Notification::fake();
        $user = $this->youth();
        $this->alertOn($user, ['q' => 'solar']);
        for ($i = 1; $i <= JobAlerts::DAILY_EMAIL_LIMIT + 2; $i++) {
            $this->solarPosting(['title' => "Solar installer {$i}"]);
        }
        $sent = $this->sentTo($user, 'job_alert');
        $this->assertCount(12, $sent);
        $this->assertSame(10, collect($sent)->filter(fn ($s) => in_array('mail', $s['channels'], true))->count());
        $this->assertSame(2, JobAlertDelivery::where('user_id', $user->id)->where('email_pending', true)->count());

        Artisan::call('ytp:job-alerts');
        $summary = Notification::sent($user, JobAlertNotice::class)->filter(fn ($n) => $n->kind === 'job_alert_summary')->values();
        $this->assertCount(1, $summary);
        $this->assertSame(['mail'], $summary[0]->via($user));
        $this->assertSame('2 more opportunities for you, already in your notifications on YTP.', $summary[0]->lines[0]);
        $this->assertSame(0, JobAlertDelivery::where('user_id', $user->id)->where('email_pending', true)->count());
        Artisan::call('ytp:job-alerts');
        $this->assertCount(1, Notification::sent($user, JobAlertNotice::class)->filter(fn ($n) => $n->kind === 'job_alert_summary'));
    }

    /** Found in the M7.9b regression run (D-202): Lusaka's midnight was bound as UTC, so the cap failed from 00:00 to 02:00 Lusaka. */
    public function test_the_daily_email_limit_holds_in_the_first_hours_of_the_lusaka_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-01 23:30:00', 'UTC')); // 01:30 on 2 February in Lusaka
        Notification::fake();
        $user = $this->youth();
        $this->alertOn($user, ['q' => 'solar']);
        for ($i = 1; $i <= JobAlerts::DAILY_EMAIL_LIMIT + 2; $i++) {
            $this->solarPosting(['title' => "Solar installer {$i}"]);
        }
        $this->assertSame(JobAlerts::DAILY_EMAIL_LIMIT, collect($this->sentTo($user, 'job_alert'))->filter(fn ($s) => in_array('mail', $s['channels'], true))->count());
    }

    public function test_a_posting_that_opens_later_is_matched_when_it_becomes_public(): void
    {
        Notification::fake();
        $user = $this->youth();
        $this->alertOn($user);
        $posting = $this->solarPosting(['opens_on' => now('Africa/Lusaka')->addDays(2)->toDateString()]);
        $this->assertSame([], $this->sentTo($user, 'job_alert'));
        $this->assertDatabaseMissing('opportunity_match_runs', ['posting_id' => $posting]);

        $this->travel(3)->days();
        Artisan::call('ytp:opportunity-matches');
        $this->assertCount(1, $this->sentTo($user, 'job_alert'));
    }

    public function test_recommendations_follow_the_profile_rules_and_are_emailed_only_when_turned_on(): void
    {
        Notification::fake();
        $match = $this->candidate();
        $interest = $this->candidate(skills: [], interests: ['solar']);
        $elsewhere = $this->candidate(province: 'lusaka');
        $internOnly = $this->candidate(openTo: ['internships']);
        $noSkill = $this->candidate(skills: ['Bookkeeping']);
        $off = $this->candidate();
        $this->actingAs($off)->putJson('/api/v1/me/job-alerts/preferences', ['recommendations_enabled' => false])->assertOk();

        $this->solarPosting();
        $sent = $this->sentTo($match, 'recommendation');
        $this->assertSame([['subject' => 'Recommended for you: Solar installer', 'channels' => ['database']]], $sent);
        $notice = Notification::sent($match, JobAlertNotice::class)->first();
        $this->assertStringContainsString('Matches your skill: Solar installation', $notice->lines[0]);
        $this->assertCount(1, $this->sentTo($interest, 'recommendation'));
        foreach ([$elsewhere, $internOnly, $noSkill, $off] as $user) {
            $this->assertSame([], $this->sentTo($user, 'recommendation'));
        }
        $this->assertDatabaseHas('job_alert_deliveries', ['user_id' => $match->id, 'source' => 'recommendation', 'saved_search_id' => null, 'emailed' => false]);

        // Remote opportunities ignore the province.
        $this->solarPosting(['title' => 'Remote solar designer', 'work_arrangement' => 'remote']);
        $this->assertCount(1, $this->sentTo($elsewhere, 'recommendation'));

        // Emails only once the person turns them on.
        $this->actingAs($match)->putJson('/api/v1/me/job-alerts/preferences', ['recommendations_email' => true])->assertOk();
        $this->solarPosting(['title' => 'Solar foreman']);
        $this->assertSame(['mail', 'database'], $this->sentTo($match, 'recommendation')[2]['channels']);
    }

    public function test_an_opportunity_found_by_a_search_and_the_profile_is_sent_once_as_an_alert(): void
    {
        Notification::fake();
        $user = $this->candidate();
        $this->alertOn($user);
        $this->solarPosting();
        $this->assertCount(1, Notification::sent($user, JobAlertNotice::class));
        $this->assertSame(['alert'], JobAlertDelivery::where('user_id', $user->id)->pluck('source')->all());
    }

    public function test_the_recommended_list_explains_each_match_and_says_why_it_is_empty(): void
    {
        $user = $this->youth();
        $this->actingAs($user)->getJson('/api/v1/me/recommendations')->assertOk()->assertJsonPath('state', 'no_profile');
        $this->saveProfile($user, ['open_to' => []])->assertSuccessful();
        $this->actingAs($user)->getJson('/api/v1/me/recommendations')->assertJsonPath('state', 'incomplete');

        $ready = $this->candidate();
        $posting = $this->solarPosting();
        $this->solarPosting(['title' => 'Bookkeeper', 'skills' => [['custom_name' => 'Bookkeeping']]]);
        $this->actingAs($ready)->getJson('/api/v1/me/recommendations')->assertOk()->assertJsonPath('state', 'ready')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $posting)
            ->assertJsonPath('data.0.reason', 'Matches your skill: Solar installation · Copperbelt');

        // Turning recommendations off empties the list (and says so).
        $this->actingAs($ready)->putJson('/api/v1/me/job-alerts/preferences', ['recommendations_enabled' => false])->assertOk();
        $this->actingAs($ready)->getJson('/api/v1/me/recommendations')->assertJsonPath('state', 'off')->assertJsonCount(0, 'data');

        $this->actingAs($this->owner)->getJson('/api/v1/me/recommendations')->assertForbidden();
    }

    public function test_preferences_are_listed_unsubscribe_stops_both_emails_and_the_download_has_them(): void
    {
        $user = $this->candidate();
        $this->actingAs($user)->getJson('/api/v1/me/saved-searches')->assertOk()
            ->assertJsonPath('preferences', ['email_enabled' => true, 'frequency' => 'instant', 'recommendations_enabled' => true, 'recommendations_email' => false])
            ->assertJsonPath('limits.emails_per_day', 10);
        $this->actingAs($user)->putJson('/api/v1/me/job-alerts/preferences', ['recommendations_email' => true])->assertOk();

        $token = JobAlertPreference::for($user->id)->unsubscribe_token;
        $this->postJson('/api/v1/job-alerts/unsubscribe', ['token' => $token])->assertOk();
        $this->assertSame(['email_enabled' => false, 'frequency' => 'instant', 'recommendations_enabled' => true, 'recommendations_email' => false],
            JobAlertPreference::settings($user->id));

        $export = $this->actingAs($user)->getJson('/api/v1/me/data-export')->assertOk();
        $this->assertSame('instant', $export->json('job_alert_preferences.frequency'));
    }
}
