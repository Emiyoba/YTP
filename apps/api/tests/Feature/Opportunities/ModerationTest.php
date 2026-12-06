<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Opportunities\Models\OpportunityAppeal;
use App\Modules\Opportunities\Models\OpportunityReport;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Talent\Models\Province;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M3.6 (D-102, D-110, M3_PLAN §M3.6): reporting and moderation. Reports by signed-in people stay
 * anonymous to the organisation; automatic flags catch money requests and contact details in titles;
 * moderators hide, remove or suspend with a reason; organisations see the action and ask for a
 * review, decided by a different moderator.
 */
class ModerationTest extends DocumentsTestCase
{
    private const MOD = '/api/v1/admin/opportunity-moderation';

    private User $owner;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withRoles('employer')->create();
        $this->org = $this->actingAs($this->owner)->postJson('/api/v1/employer/organisations', ['name' => 'Copperbelt Solar Ltd', 'type' => 'company', 'contact_email' => 'hiring@solar.example'])
            ->assertCreated()->json('data.id');
        DB::table('organisations')->where('id', $this->org)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $this->org)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear()]);
    }

    private function posting(array $overrides = []): string
    {
        $id = $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/postings", array_replace([
            'type' => 'job', 'title' => 'Solar technician', 'description' => 'Install systems.', 'responsibilities' => 'Install panels.',
            'requirements' => 'A certificate.', 'experience_level' => 'entry', 'province_id' => Province::where('slug', 'copperbelt')->value('id'),
            'work_arrangement' => 'on_site', 'employment_type' => 'full_time', 'openings' => 1,
            'closing_date' => now('Africa/Lusaka')->addDays(30)->toDateString(),
        ], $overrides))->assertCreated()->json('data.id');
        $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$id}/publish", ['confirm_no_fees' => true])->assertOk();

        return $id;
    }

    private function moderator(): User
    {
        return User::factory()->withRoles('iaz_admin')->create();
    }

    public function test_signed_in_people_report_public_postings_and_organisations_anonymously(): void
    {
        $posting = $this->posting();
        $this->freshRequestGuards();
        $this->flushSession();
        $this->postJson('/api/v1/opportunity-reports', ['posting_id' => $posting, 'reason' => 'fraud'])->assertUnauthorized();
        $youth = User::factory()->withRoles('youth')->create();
        $this->actingAsFresh($youth)->postJson('/api/v1/opportunity-reports', ['posting_id' => $posting, 'reason' => 'nonsense'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->actingAs($youth)->postJson('/api/v1/opportunity-reports', ['posting_id' => $posting, 'reason' => 'other'])->assertUnprocessable()->assertJsonValidationErrors('details');
        $this->actingAs($youth)->postJson('/api/v1/opportunity-reports', ['posting_id' => $posting, 'reason' => 'fraud', 'details' => 'They asked for a deposit by phone.'])->assertCreated();
        $this->actingAs($youth)->postJson('/api/v1/opportunity-reports', ['posting_id' => $posting, 'reason' => 'misleading'])->assertUnprocessable()->assertJsonValidationErrors('report');
        $this->actingAs($youth)->postJson('/api/v1/opportunity-reports', ['organisation_id' => $this->org, 'reason' => 'misleading'])->assertCreated();
        $this->actingAs($youth)->postJson('/api/v1/opportunity-reports', ['posting_id' => (string) Str::uuid(), 'reason' => 'fraud'])->assertNotFound();
        $this->assertSame(2, OpportunityReport::count());

        // The organisation never sees reports or reporters.
        $notices = $this->actingAs($this->owner)->getJson("/api/v1/employer/organisations/{$this->org}/moderation")->assertOk()->json();
        $this->assertSame([], $notices['data']);
        $this->assertStringNotContainsString($youth->email, json_encode($notices));
    }

    public function test_postings_asking_for_money_or_with_contact_details_in_the_title_are_flagged_but_stay_live(): void
    {
        $clean = $this->posting();
        $this->assertSame(0, OpportunityReport::count());
        $money = $this->posting(['title' => 'Field officer', 'requirements' => 'Successful applicants pay a registration fee of K500.']);
        $contact = $this->posting(['title' => 'Driver, call 0977 123 456']);
        $flags = OpportunityReport::where('automatic', true)->get();
        $this->assertEqualsCanonicalizing([[$money, 'asks_for_money'], [$contact, 'contact_in_title']], $flags->map(fn ($r) => [$r->posting_id, $r->reason])->all());
        $this->assertStringContainsString('registration fee', $flags->firstWhere('posting_id', $money)->details);
        $this->assertSame([Posting::VISIBLE, Posting::VISIBLE], Posting::whereIn('id', [$money, $contact])->pluck('moderation_status')->all(), 'No pre-approval (D-068)');

        // Editing again does not duplicate an open flag.
        $this->actingAs($this->owner)->patchJson("/api/v1/employer/organisations/{$this->org}/postings/{$money}", ['description' => 'Updated text.'])->assertOk();
        $this->assertSame(1, OpportunityReport::where('posting_id', $money)->count());
        $this->assertSame(0, OpportunityReport::where('posting_id', $clean)->count());
    }

    public function test_only_moderators_reach_the_queue(): void
    {
        foreach (['youth', 'employer', 'iaz_staff', 'registry_officer'] as $role) {
            $this->actingAs(User::factory()->withRoles($role)->create())->getJson(self::MOD.'/reports')->assertForbidden();
        }
        foreach (['iaz_admin', 'super_admin'] as $role) {
            $this->actingAs(User::factory()->withRoles($role)->create())->getJson(self::MOD.'/reports')->assertOk();
        }
    }

    public function test_hiding_a_posting_takes_it_out_of_public_view_and_stops_applications_until_restored(): void
    {
        $posting = $this->posting();
        $youth = User::factory()->withRoles('youth')->create();
        $this->actingAs($youth)->postJson('/api/v1/opportunity-reports', ['posting_id' => $posting, 'reason' => 'misleading'])->assertCreated();
        $mod = $this->moderator();

        $queue = $this->actingAs($mod)->getJson(self::MOD.'/reports')->assertOk()->json('data');
        $this->assertSame([[$posting, 1, ['misleading']]], array_map(fn ($r) => [$r['posting']['id'], $r['reports'], $r['reasons']], $queue));
        $target = $this->actingAs($mod)->getJson(self::MOD."/target?organisation_id={$this->org}&posting_id={$posting}")->assertOk()->json('data');
        $this->assertSame(['hide_posting', 'remove_posting', 'suspend_organisation'], $target['available']);
        $this->assertArrayNotHasKey('reporter_id', $target['reports'][0]);

        $this->actingAs($mod)->postJson(self::MOD.'/actions', ['organisation_id' => $this->org, 'posting_id' => $posting, 'action' => 'hide_posting'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->actingAs($mod)->postJson(self::MOD.'/actions', ['organisation_id' => $this->org, 'posting_id' => $posting, 'action' => 'hide_posting', 'reason' => 'The pay shown is not what the job pays.'])->assertCreated();
        $this->assertSame('actioned', OpportunityReport::sole()->status);
        $this->getJson("/api/v1/opportunities/{$posting}", ['Accept' => 'application/json'])->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/opportunities', ['Accept' => 'application/json'])->json('data'));
        $this->actingAs($this->owner)->getJson("/api/v1/employer/organisations/{$this->org}/postings/{$posting}")->assertJsonPath('data.moderation_status', 'hidden');
        $notice = $this->actingAs($this->owner)->getJson("/api/v1/employer/organisations/{$this->org}/moderation")->json('data.0');
        $this->assertSame(['Posting hidden', 'The pay shown is not what the job pays.', null, true], [$notice['label'], $notice['reason'], $notice['moderator'], $notice['can_appeal']]);

        $this->actingAs($mod)->postJson(self::MOD.'/actions', ['organisation_id' => $this->org, 'posting_id' => $posting, 'action' => 'restore_posting', 'reason' => 'The organisation corrected the pay.'])->assertCreated();
        $this->getJson("/api/v1/opportunities/{$posting}", ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(2, AuditLog::where('action', 'opportunity.moderated')->count());
        // M3.8: the owner is told of each action, never who took it.
        $notices = $this->actingAs($this->owner)->getJson('/api/v1/me/notifications?workspace=employer')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['YTP has restored your posting "Solar technician".', 'YTP has hidden your posting "Solar technician".'], array_column($notices, 'body'));
        $this->assertStringNotContainsString($mod->first_name, json_encode($notices));
    }

    public function test_a_removed_posting_cannot_be_edited_or_restored_except_by_an_appeal_decided_by_another_moderator(): void
    {
        $posting = $this->posting();
        $first = $this->moderator();
        $second = $this->moderator();
        $action = $this->actingAs($first)->postJson(self::MOD.'/actions', ['organisation_id' => $this->org, 'posting_id' => $posting, 'action' => 'remove_posting', 'reason' => 'Asks applicants to pay a fee.'])
            ->assertCreated()->json('data.id');
        $this->actingAs($this->owner)->patchJson("/api/v1/employer/organisations/{$this->org}/postings/{$posting}", ['title' => 'Changed'])->assertStatus(409);
        $this->actingAs($first)->postJson(self::MOD.'/actions', ['organisation_id' => $this->org, 'posting_id' => $posting, 'action' => 'restore_posting', 'reason' => 'Changed my mind.'])->assertStatus(409);

        $recruiter = User::factory()->withRoles('employer')->create();
        OrganisationMember::create(['organisation_id' => $this->org, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $this->actingAs($recruiter)->postJson("/api/v1/employer/organisations/{$this->org}/moderation/{$action}/appeal", ['message' => 'We never ask for fees.'])->assertForbidden();
        $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/moderation/{$action}/appeal", ['message' => 'The fee wording was a mistake and has been removed from our template.'])->assertCreated();
        $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/moderation/{$action}/appeal", ['message' => 'Again'])->assertStatus(409);

        $appeal = OpportunityAppeal::sole();
        $this->assertTrue($this->actingAs($first)->getJson(self::MOD.'/appeals')->json('data.0.mine'));
        $this->actingAs($first)->postJson(self::MOD."/appeals/{$appeal->id}/decide", ['decision' => 'overturned', 'reason' => 'Accepted.'])->assertForbidden();
        $this->actingAs($second)->postJson(self::MOD."/appeals/{$appeal->id}/decide", ['decision' => 'overturned', 'reason' => 'The wording was a template error; no fee was charged.'])->assertOk();
        $this->assertSame(Posting::VISIBLE, Posting::findOrFail($posting)->moderation_status);
        $this->actingAs($second)->postJson(self::MOD."/appeals/{$appeal->id}/decide", ['decision' => 'upheld', 'reason' => 'Again.'])->assertStatus(409);
        $notices = $this->actingAs($this->owner)->getJson("/api/v1/employer/organisations/{$this->org}/moderation")->json('data');
        $this->assertSame(['Posting restored', 'Posting removed'], array_column($notices, 'label'));
        $this->assertSame(['overturned', true], [$notices[1]['appeal']['status'], $notices[1]['reversed']]);
    }

    public function test_suspension_hides_the_organisation_stops_publishing_and_applications_and_can_be_lifted(): void
    {
        $posting = $this->posting();
        $mod = $this->moderator();
        $this->actingAs($mod)->postJson(self::MOD.'/actions', ['organisation_id' => $this->org, 'action' => 'suspend_organisation', 'reason' => 'Several reports of fake jobs.'])->assertCreated();
        $this->assertTrue(Organisation::findOrFail($this->org)->isSuspended());
        $this->assertSame('verified', Organisation::findOrFail($this->org)->verification_status, 'Verification is untouched');
        $this->getJson("/api/v1/organisations/{$this->org}", ['Accept' => 'application/json'])->assertNotFound();
        $this->getJson("/api/v1/opportunities/{$posting}", ['Accept' => 'application/json'])->assertNotFound();
        $this->actingAs($this->owner)->getJson("/api/v1/employer/organisations/{$this->org}")->assertJsonPath('data.suspended', true);

        $draft = $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/postings", ['type' => 'job', 'title' => 'Another role', 'description' => 'D', 'responsibilities' => 'R',
            'requirements' => 'Q', 'experience_level' => 'entry', 'work_arrangement' => 'remote', 'employment_type' => 'full_time', 'openings' => 1,
            'closing_date' => now('Africa/Lusaka')->addDays(10)->toDateString()])->json('data.id');
        $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$draft}/publish", ['confirm_no_fees' => true])->assertStatus(409);

        $this->actingAs($mod)->postJson(self::MOD.'/actions', ['organisation_id' => $this->org, 'action' => 'suspend_organisation', 'reason' => 'Again.'])->assertStatus(409);
        $this->actingAs($mod)->postJson(self::MOD.'/actions', ['organisation_id' => $this->org, 'action' => 'lift_suspension', 'reason' => 'Reports were not confirmed.'])->assertCreated();
        $this->getJson("/api/v1/opportunities/{$posting}", ['Accept' => 'application/json'])->assertOk();
    }

    public function test_database_guards_hold_when_the_api_is_bypassed(): void
    {
        $posting = $this->posting();
        $youth = User::factory()->withRoles('youth')->create();
        DB::table('organisations')->where('id', $this->org)->update(['suspended_at' => now()]);
        $this->assertRefused(fn () => DB::table('applications')->insert([
            'id' => (string) Str::uuid(), 'posting_id' => $posting, 'user_id' => $youth->id, 'status' => 'submitted', 'cv_source' => 'builder',
            'cv_content' => '{}', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]), 'not accepting applications');
        DB::table('organisations')->where('id', $this->org)->update(['suspended_at' => null]);

        DB::table('postings')->where('id', $posting)->update(['moderation_status' => 'removed']);
        $this->assertRefused(fn () => DB::table('postings')->where('id', $posting)->update(['moderation_status' => 'visible']), 'restored only by an appeal decision');
        // A closed posting can still be hidden (only its moderation status changes).
        $other = $this->posting(['title' => 'Closed role']);
        $this->actingAs($this->owner)->postJson("/api/v1/employer/organisations/{$this->org}/postings/{$other}/close")->assertOk();
        DB::table('postings')->where('id', $other)->update(['moderation_status' => 'hidden']);
        $this->assertSame('hidden', Posting::findOrFail($other)->moderation_status);

        $mod = $this->moderator();
        $actionId = (string) Str::uuid();
        DB::table('opportunity_moderation_actions')->insert(['id' => $actionId, 'organisation_id' => $this->org, 'posting_id' => $other, 'action' => 'hide_posting', 'reason' => 'Misleading.', 'moderator_id' => $mod->id]);
        $this->assertRefused(fn () => DB::table('opportunity_moderation_actions')->where('id', $actionId)->update(['reason' => 'Edited']), 'Moderation actions cannot change');
        $appealId = (string) Str::uuid();
        DB::table('opportunity_appeals')->insert(['id' => $appealId, 'action_id' => $actionId, 'organisation_id' => $this->org, 'message' => 'Please review.', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertRefused(fn () => DB::table('opportunity_appeals')->where('id', $appealId)->update(['status' => 'upheld', 'decided_by' => $mod->id, 'decision_reason' => 'Fine.', 'decided_at' => now()]),
            'someone other than the moderator');
    }

    private function assertRefused(callable $statement, string $message): void
    {
        try {
            DB::transaction($statement);
            $this->fail("Allowed, expected: {$message}");
        } catch (QueryException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }
}
