<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use App\Modules\Opportunities\Services\OpportunityNotifier;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\TalentExperience;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M3.8 (D-102 item D6, D-113, M3_PLAN §M3.8): notices by email and in a simple list per workspace.
 * Young people hear about their applications and invitations; an organisation's owners (and a
 * posting's creator) hear about verification, new applications (a daily digest), closing postings
 * and moderation. Each list is the signed-in person's own; reminders are sent once.
 */
class NotificationTest extends DocumentsTestCase
{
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

    private function publishPosting(User $creator, int $days = 30): string
    {
        $id = $this->actingAs($creator)->postJson("/api/v1/employer/organisations/{$this->org}/postings", [
            'type' => 'job', 'title' => 'Solar technician', 'description' => 'Install systems.', 'responsibilities' => 'Install panels.',
            'requirements' => 'A certificate.', 'experience_level' => 'entry', 'province_id' => Province::where('slug', 'copperbelt')->value('id'),
            'work_arrangement' => 'on_site', 'employment_type' => 'full_time', 'openings' => 1,
            'closing_date' => now('Africa/Lusaka')->addDays($days)->toDateString(),
        ])->assertCreated()->json('data.id');
        $this->actingAs($creator)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$id}/publish", ['confirm_no_fees' => true])->assertOk();

        return $id;
    }

    /** A young person who has applied to the posting. @return array{0: User, 1: string} the person and the application id */
    private function applied(): array
    {
        $user = $this->youth();
        $this->saveProfile($user)->assertSuccessful();
        (new TalentExperience)->forceFill(['user_id' => $user->id, 'type' => 'employment', 'title' => 'Electrician', 'organisation' => 'ZESCO',
            'start_date' => '2023-01-01', 'is_current' => true, 'position' => 0])->save();
        $cv = $this->actingAs($user)->postJson('/api/v1/me/cvs', ['title' => 'Technician CV', 'template' => 'classic'])->assertCreated()->json('data.id');
        $this->actingAs($user)->postJson("/api/v1/me/cvs/{$cv}/versions")->assertCreated();
        $id = $this->actingAs($user)->postJson('/api/v1/me/applications', ['posting_id' => $this->posting, 'cv_version_id' => CvVersion::where('cv_id', $cv)->value('id')])
            ->assertCreated()->json('data.id');

        return [$user, $id];
    }

    /** @return list<array<string, mixed>> */
    private function dailySummary(User $member): void
    {
        $this->actingAs($member)->putJson("/api/v1/employer/organisations/{$this->org}/notice-preference", ['mode' => 'daily'])->assertOk();
    }

    private function list(User $user, string $workspace): array
    {
        return $this->actingAs($user)->getJson("/api/v1/me/notifications?workspace={$workspace}")->assertOk()->json('data');
    }

    private function sweep(): void
    {
        Artisan::call('ytp:opportunity-reminders');
    }

    public function test_the_applicant_hears_that_the_application_was_sent_and_when_its_status_changes(): void
    {
        [$user, $application] = $this->applied();
        $sent = $this->list($user, 'talent');
        $this->assertSame([['application_received', 'Your application for Solar technician was sent', "/app/talent/jobs/applications/{$application}", false]],
            array_map(fn ($n) => [$n['kind'], $n['title'], $n['link'], $n['read']], $sent));
        $this->assertSame([], $this->list($user, 'employer'), 'Each workspace has its own list');

        $move = fn (string $to) => $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$this->posting}/applications/{$application}/status", ['status' => $to]);
        $move('under_review')->assertOk();
        $move('shortlisted')->assertOk();
        $this->assertEqualsCanonicalizing([
            'Your application for Solar technician at Copperbelt Solar Ltd was sent.',
            'Your application for Solar technician at Copperbelt Solar Ltd has been shortlisted.',
            'Your application for Solar technician at Copperbelt Solar Ltd is being reviewed.',
        ], array_column($this->list($user, 'talent'), 'body'));
        // M3.10.1 (D-134): the organisation hears about the application straight away (not about status moves).
        $this->assertSame(['New application for Solar technician'], array_column($this->list($this->owner, 'employer'), 'title'));

        // Mail goes too, with a link into YTP and nothing about who moved it.
        Notification::fake();
        $move('unsuccessful')->assertOk();
        Notification::assertSentTo($user, OpportunityNotice::class, function (OpportunityNotice $n, array $channels) use ($user) {
            $mail = $n->toMail($user);

            return $channels === ['mail', 'database'] && $n->kind === 'application_status_changed'
                && str_contains($mail->actionUrl, '/app/talent/jobs/applications/') && ! str_contains(implode(' ', $mail->introLines), $this->owner->full_name);
        });
        Notification::assertNotSentTo($this->owner, OpportunityNotice::class);
    }

    public function test_each_person_reads_only_their_own_list_and_marks_it_read(): void
    {
        [$user] = $this->applied();
        [$other] = $this->applied();
        $mine = $this->list($user, 'talent')[0]['id'];
        $theirs = $this->list($other, 'talent')[0]['id'];

        $this->actingAs($user)->getJson('/api/v1/me/notifications')->assertUnprocessable()->assertJsonValidationErrors('workspace');
        $this->actingAs($user)->getJson('/api/v1/me/notifications?workspace=admin')->assertUnprocessable()->assertJsonValidationErrors('workspace');
        $this->actingAs($user)->getJson('/api/v1/me/notifications?workspace=talent')->assertJsonPath('unread', 1)->assertJsonPath('meta.total', 1);

        $this->actingAs($user)->postJson("/api/v1/me/notifications/{$theirs}/read")->assertNotFound();
        $this->actingAs($user)->postJson('/api/v1/me/notifications/'.Str::uuid().'/read')->assertNotFound();
        $this->assertNull(DatabaseNotification::find($theirs)->read_at);
        $this->actingAs($user)->postJson("/api/v1/me/notifications/{$mine}/read")->assertOk()->assertJsonPath('data.read', true);
        $this->actingAs($user)->getJson('/api/v1/me/notifications?workspace=talent')->assertJsonPath('unread', 0)->assertJsonPath('data.0.read', true);

        $this->actingAs($other)->postJson('/api/v1/me/notifications/read-all')->assertJsonValidationErrors('workspace');
        $this->actingAs($other)->postJson('/api/v1/me/notifications/read-all', ['workspace' => 'employer'])->assertJsonPath('data.marked', 0);
        $this->actingAs($other)->postJson('/api/v1/me/notifications/read-all', ['workspace' => 'talent'])->assertJsonPath('data.marked', 1);
        $this->assertSame(0, DB::table('notifications')->whereIn('notifiable_id', [$user->id, $other->id])->whereNull('read_at')->count());

        // Notifications go with the account.
        app(AccountDeletionService::class)->delete($other->fresh());
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $other->id)->count());
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $user->id)->count());

        // Signed-out requests are refused.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me/notifications?workspace=talent', ['Accept' => 'application/json'])->assertUnauthorized();
    }

    public function test_the_daily_round_sends_digests_and_reminders_once_to_owners_and_the_creator(): void
    {
        // The scheduled time, so that a digest's day cannot change during the test.
        $this->travelTo(now('Africa/Lusaka')->setTime(7, 0));
        // M3.10.1 (D-134): the digest is for people who choose one summary a day.
        $this->dailySummary($this->owner);
        $recruiter = User::factory()->withRoles('employer')->create();
        OrganisationMember::create(['organisation_id' => $this->org, 'user_id' => $recruiter->id, 'role' => 'recruiter']);
        $bystander = User::factory()->withRoles('employer')->create();
        OrganisationMember::create(['organisation_id' => $this->org, 'user_id' => $bystander->id, 'role' => 'recruiter']);
        $closing = $this->publishPosting($recruiter, days: 2);
        $this->applied();
        $this->applied();
        DB::table('organisations')->where('id', $this->org)->update(['verification_expires_at' => now()->addDays(20)]);

        $this->sweep();
        $owner = $this->list($this->owner, 'employer');
        $this->assertEqualsCanonicalizing(['new_applications', 'posting_closing_soon', 'verification_expiring'], array_column($owner, 'kind'));
        $this->assertContains('2 new applications for Solar technician', array_column($owner, 'title'));
        $this->assertSame(["/app/employer/organisations/{$this->org}/postings/{$closing}"],
            array_column(array_filter($owner, fn ($n) => $n['kind'] === 'posting_closing_soon'), 'link'));
        $this->assertSame(['posting_closing_soon'], array_column($this->list($recruiter, 'employer'), 'kind'), 'The creator hears about their own posting only');
        $this->assertSame([], $this->list($bystander, 'employer'));

        // Running again sends no repeats, and an old application is not counted again.
        $this->travel(2)->hours();
        $this->sweep();
        $this->assertCount(3, $this->list($this->owner, 'employer'));
        $this->travel(1)->days();
        $this->sweep();
        $this->assertCount(3, $this->list($this->owner, 'employer'));
        $this->assertSame(['digests' => 0, 'closing' => 0, 'expiring' => 0], app(OpportunityNotifier::class)->dailyRound());
    }

    public function test_a_second_round_before_the_queue_runs_sends_nothing_again(): void
    {
        // Found in the browser regression: two rounds in a row sent the digest twice, because the
        // list entry was written by the queue worker after the second round had checked for it.
        $this->travelTo(now('Africa/Lusaka')->setTime(7, 0));
        $this->dailySummary($this->owner);
        $this->applied();
        // A queue no worker reads during the test: emails wait in it, list entries must not.
        config(['queue.default' => 'database']);
        $this->sweep();
        $this->sweep();
        $this->assertSame(['new_applications'], array_column($this->list($this->owner, 'employer'), 'kind'));
        $this->assertSame(1, DB::table('jobs')->count(), 'One email waits for the worker');
    }

    public function test_closing_verification_and_inactive_people(): void
    {
        $this->travel(31)->days();
        Artisan::call('ytp:postings-close-past');
        $this->assertSame(['posting_closed'], array_column($this->list($this->owner, 'employer'), 'kind'));

        $organisation = Organisation::findOrFail($this->org);
        app(OpportunityNotifier::class)->verificationDecided($organisation, Organisation::CHANGES_REQUESTED, 'The TPIN does not match.');
        $notice = collect($this->list($this->owner, 'employer'))->firstWhere('kind', 'verification_decided');
        $this->assertSame(['verification_decided', 'Changes requested for Copperbelt Solar Ltd', "/app/employer/organisations/{$this->org}/verification"],
            [$notice['kind'], $notice['title'], $notice['link']]);

        // Suspended accounts are not notified.
        $this->owner->forceFill(['status' => User::STATUS_SUSPENDED])->save();
        app(OpportunityNotifier::class)->verificationDecided($organisation, Organisation::VERIFIED, 'All documents match.');
        $this->assertSame(2, DB::table('notifications')->where('notifiable_id', $this->owner->id)->count());
        $this->assertSame(Posting::CLOSED, Posting::find($this->posting)->status);

        // An approval note stays internal (D-104 item 4): neither the email nor the list carries it.
        $this->owner->forceFill(['status' => 'active'])->save();
        Notification::fake();
        app(OpportunityNotifier::class)->verificationDecided($organisation, Organisation::VERIFIED, 'Internal: PACRA checked by phone.');
        Notification::assertSentTo($this->owner, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'verification_decided'
            && $n->subject === 'Copperbelt Solar Ltd is verified'
            && ! str_contains(json_encode([$n->lines, $n->toArray($this->owner)]), 'PACRA checked'));
    }

    public function test_the_polled_unread_count_and_logout_run_one_at_a_time_per_session(): void
    {
        // Otherwise an unread request still running when the person logs out saves the signed-in
        // session back into Redis and the browser keeps it (M3.10 regression, found end to end).
        foreach (['api.v1.auth.logout', 'api.v1.me.notifications.unread'] as $name) {
            $route = app('router')->getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertSame(5, $route->locksFor(), "{$name} must use session blocking");
            $this->assertSame(5, $route->waitsFor(), $name);
        }
    }
}
