<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Opportunities\Models\ApplicationEmailBatch;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;

/**
 * M3.10.1 (M3_10_PLAN §1, D-134 T1, T2): organisations hear about each application straight away, in
 * YTP and by email, without floods from busy postings; anyone may choose one summary a day instead.
 */
class InstantApplicationNoticeTest extends M39TestCase
{
    /** @return list<array<string, mixed>> */
    private function employerNotices(User $user): array
    {
        return array_values(array_filter($this->notices($user, 'employer'), fn ($n) => $n['kind'] === 'new_applications'));
    }

    private function emailsTo(User $user): array
    {
        return Notification::sent($user, OpportunityNotice::class)
            ->filter(fn (OpportunityNotice $n) => $n->kind === 'new_applications' && $n->channels === ['mail'])
            ->map(fn (OpportunityNotice $n) => $n->subject)->values()->all();
    }

    public function test_each_application_is_shown_at_once_and_an_unread_notice_is_updated_not_repeated(): void
    {
        Notification::fake();
        $this->applied();
        $list = $this->employerNotices($this->owner);
        $this->assertCount(1, $list);
        $this->assertSame('New application for Solar technician', $list[0]['title']);
        $this->assertStringEndsWith("/postings/{$this->posting}/applications", $list[0]['link']);
        // The first application of the hour is emailed at once; the email never names the applicant.
        $this->assertSame(['New application for Solar technician'], $this->emailsTo($this->owner));

        // A second one updates the unread notice and waits for the hourly email.
        $this->applied();
        $list = $this->employerNotices($this->owner);
        $this->assertCount(1, $list);
        $this->assertSame('2 new applications for Solar technician', $list[0]['title']);
        $this->assertFalse($list[0]['read']);
        $this->assertCount(1, $this->emailsTo($this->owner));

        // Once read, the next application starts a new notice.
        $this->actingAs($this->owner)->postJson("/api/v1/me/notifications/{$list[0]['id']}/read")->assertOk();
        $this->applied();
        $list = $this->employerNotices($this->owner);
        $this->assertCount(2, $list);
        // Both were written in the same second, so they may come back in either order.
        $this->assertSame(['New application for Solar technician'], array_column(array_filter($list, fn ($n) => ! $n['read']), 'title'));

        // When the hour ends, the two later applications go in one email; a second sweep sends nothing.
        Artisan::call('ytp:application-emails');
        $this->assertCount(1, $this->emailsTo($this->owner));
        $this->travel(61)->minutes();
        Artisan::call('ytp:application-emails');
        Artisan::call('ytp:application-emails');
        $this->assertSame(['New application for Solar technician', '2 more applications for Solar technician'], $this->emailsTo($this->owner));

        // A new hour starts with an email at once again.
        $this->applied();
        $this->assertCount(3, $this->emailsTo($this->owner));
    }

    public function test_recruiters_hear_only_about_their_postings_and_anyone_may_choose_a_daily_summary(): void
    {
        $recruiter = User::factory()->withRoles('employer')->create();
        OrganisationMember::create(['organisation_id' => $this->org, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $mine = $this->publishPosting($recruiter, ['title' => 'Stores clerk']);

        $this->actingAs($recruiter)->getJson("/api/v1/employer/organisations/{$this->org}/notice-preference")->assertOk()
            ->assertJsonPath('data', ['mode' => 'instant', 'covers' => 'my_postings']);
        $this->actingAs($this->owner)->putJson("/api/v1/employer/organisations/{$this->org}/notice-preference", ['mode' => 'daily'])->assertOk()
            ->assertJsonPath('data', ['mode' => 'daily', 'covers' => 'all_postings']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'organisation.notice_preference_changed']);
        $this->actingAs($this->owner)->putJson("/api/v1/employer/organisations/{$this->org}/notice-preference", ['mode' => 'weekly'])->assertUnprocessable();
        $this->actingAs(User::factory()->withRoles('employer')->create())->getJson("/api/v1/employer/organisations/{$this->org}/notice-preference")->assertNotFound();

        $this->applied();        // the owner's posting
        $this->applied($mine);   // the recruiter's posting
        $this->assertSame([], $this->employerNotices($this->owner));
        $this->assertSame(['New application for Stores clerk'], array_column($this->employerNotices($recruiter), 'title'));

        // The 07:00 summary goes only to those who chose it: the owner, for both postings.
        Artisan::call('ytp:opportunity-reminders');
        $this->assertEqualsCanonicalizing(['1 new application for Solar technician', '1 new application for Stores clerk'],
            array_column($this->employerNotices($this->owner), 'title'));
        $this->assertCount(1, $this->employerNotices($recruiter));
        $this->assertSame(0, ApplicationEmailBatch::where('user_id', $this->owner->id)->count());
    }

    public function test_the_header_shows_unread_counts_per_workspace(): void
    {
        $this->actingAs($this->owner)->getJson('/api/v1/me/notifications/unread')->assertOk()->assertJsonPath('data', ['talent' => 0, 'employer' => 0, 'mentorship' => 0, 'learning' => 0]);
        [$applicant] = $this->applied();
        $this->applied();
        $this->actingAs($this->owner)->getJson('/api/v1/me/notifications/unread')->assertJsonPath('data.employer', 1);
        $this->actingAs($applicant)->getJson('/api/v1/me/notifications/unread')->assertJsonPath('data', ['talent' => 1, 'employer' => 0, 'mentorship' => 0, 'learning' => 0]);
        $this->getJson('/api/v1/me/notifications/unread')->assertOk();
        auth()->forgetGuards();
        $this->getJson('/api/v1/me/notifications/unread')->assertUnauthorized();
    }
}
