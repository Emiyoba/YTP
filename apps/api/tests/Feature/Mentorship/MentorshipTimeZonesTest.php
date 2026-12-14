<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorAvailabilityRule;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * M7.11 (M7_11_PLAN V4, M7_PLAN §7 "times shown correctly across time zones", H20): a mentor in London and a
 * mentee in Lusaka, across the night the United Kingdom moves its clocks forward (28 March 2027). Free times
 * follow the mentor's zone, the API answers in UTC, and each person's notices show their own local time.
 */
class MentorshipTimeZonesTest extends IdentityTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        RateLimiter::for('mentorship-writes', fn () => Limit::none());
        $this->travelTo(CarbonImmutable::parse('2027-03-20 06:00:00', 'UTC'));
    }

    private function person(string $zone, string ...$roles): User
    {
        $user = $this->user(...$roles);
        $user->forceFill(['mentorship_adult_declared_at' => now(), 'time_zone' => $zone])->save();

        return $user;
    }

    /** The notice lines one person received of a kind, one per line. */
    private function lines(User $to, string $kind): string
    {
        $lines = [];
        Notification::assertSentTo($to, OpportunityNotice::class, function (OpportunityNotice $n) use ($kind, &$lines) {
            if ($n->kind === $kind) {
                $lines = [...$lines, ...$n->lines];
            }

            return $n->kind === $kind;
        });

        return implode(PHP_EOL, $lines);
    }

    public function test_free_times_bookings_notices_and_the_calendar_across_zones_and_a_clock_change(): void
    {
        $mentor = $this->person('Europe/London', 'mentor', 'youth');
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 3, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();
        // Mondays and Fridays, 09:00 to 10:00 in London.
        foreach ([1, 5] as $day) {
            MentorAvailabilityRule::create(['mentor_profile_id' => $profile->id, 'weekday' => $day, 'starts_at' => '09:00', 'ends_at' => '10:00']);
        }
        $mentee = $this->person('Africa/Lusaka', 'youth');
        $m = Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now()]);

        // Before the change London is on UTC (09:00 = 09:00Z); after it, on UTC+1 (09:00 = 08:00Z).
        $free = $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/mentorships/{$m->id}/free-times")->assertOk()->json('data.*.starts_at');
        $this->assertContains('2027-03-26T09:00:00Z', $free, 'Friday before the change');
        $this->assertContains('2027-03-29T08:00:00Z', $free, 'Monday after the change');
        $this->assertNotContains('2027-03-29T09:00:00Z', $free);

        // The mentee books 10:00 Lusaka time (UTC+2) on the Monday: the mentor's 09:00.
        $session = $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/mentorships/{$m->id}/sessions", ['mode' => 'book', 'starts_at' => '2027-03-29T10:00:00+02:00', 'title' => 'CV review'])
            ->assertCreated()->assertJsonPath('data.starts_at', '2027-03-29T08:00:00Z')->json('data.id');
        $this->assertStringContainsString('has booked a mentorship session on Monday 29 March 2027 at 09:00 (Europe/London).', $this->lines($mentor, 'mentorship_session_booked'));

        // The reminder about a day before: each person reads their own clock.
        $this->travelTo(CarbonImmutable::parse('2027-03-28 09:00:00', 'UTC'));
        $this->artisan('ytp:mentorship-sessions')->assertSuccessful();
        $this->assertStringContainsString('Reminder: "CV review" is on Monday 29 March 2027 at 10:00 (Africa/Lusaka).', $this->lines($mentee, 'mentorship_session_reminder'));
        $this->assertStringContainsString('Reminder: "CV review" is on Monday 29 March 2027 at 09:00 (Europe/London).', $this->lines($mentor, 'mentorship_session_reminder'));

        // The calendar file is in UTC, so every calendar shows the right local time.
        $ics = $this->actingAsFresh($mentor)->get("/api/v1/mentorship/sessions/{$session}/calendar.ics")->assertOk()->getContent();
        $this->assertStringContainsString('DTSTART:20270329T080000Z', $ics);
        $this->assertStringContainsString('DTEND:20270329T090000Z', $ics);
    }
}
