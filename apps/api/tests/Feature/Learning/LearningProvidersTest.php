<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Identity\Services\UserAdministration;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Models\LearningProviderEvent;
use App\Modules\Learning\Services\LearningKeys;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Identity\IdentityTestCase;

/** M8.2 (M8_1_DESIGN §11, D-214): learning providers, organisation learning keys and course categories. */
class LearningProvidersTest extends IdentityTestCase
{
    private User $owner;

    private User $recruiter;

    private Organisation $org;

    private OrganisationMember $ownerMember;

    private OrganisationMember $recruiterMember;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->owner = $this->user('employer');
        $this->recruiter = $this->user('employer');
        $this->org = $this->organisation('Kitwe Skills Trust');
        $this->ownerMember = OrganisationMember::create(['organisation_id' => $this->org->id, 'user_id' => $this->owner->id, 'role' => 'owner', 'joined_at' => now()]);
        $this->recruiterMember = OrganisationMember::create(['organisation_id' => $this->org->id, 'user_id' => $this->recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
    }

    private function organisation(string $name, bool $verified = true): Organisation
    {
        $org = Organisation::create(['name' => $name, 'type' => 'ngo', 'contact_email' => 'trust@example.org']);
        if ($verified) {
            DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
            DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addMonths(12)]);
            $org->refresh();
        }

        return $org;
    }

    private function url(string $path = '', ?Organisation $org = null): string
    {
        return '/api/v1/employer/organisations/'.($org ?? $this->org)->id."/learning{$path}";
    }

    private function grant(OrganisationMember $member, string ...$keys): void
    {
        foreach ($keys as $key) {
            Key::create(['organisation_member_id' => $member->id, 'permission' => $key, 'granted_by' => $this->owner->id, 'granted_at' => now()]);
        }
    }

    private function requestAsOwner(): string
    {
        $this->actingAsFresh($this->owner)->postJson($this->url('/provider-request'), ['public_name' => 'Kitwe Skills Academy', 'about' => 'Short courses for school leavers.'])
            ->assertOk()->assertJsonPath('data.provider.status', 'requested');

        return LearningProvider::where('organisation_id', $this->org->id)->value('id');
    }

    // ---- Roles and permissions ------------------------------------------------------------------

    public function test_roles_and_permissions_follow_the_design(): void
    {
        $this->assertTrue($this->user('training_partner')->hasPermission('learning.provide'));
        $reviewer = $this->user('learning_reviewer');
        $this->assertTrue($reviewer->hasPermission('learning.review'));
        $this->assertTrue($reviewer->hasPermission('workspace.admin.access'));
        $this->assertFalse($reviewer->hasPermission('learning.providers.manage'));
        // Z2: administrators do not review by default.
        foreach (['iaz_admin', 'super_admin'] as $role) {
            $admin = $this->user($role);
            $this->assertFalse($admin->hasPermission('learning.review'), $role);
            foreach (['learning.moderate', 'learning.providers.manage', 'learning.certificates.manage', 'learning.monitor'] as $p) {
                $this->assertTrue($admin->hasPermission($p), "{$role} {$p}");
            }
        }
        $this->assertTrue($this->user('iaz_staff')->hasPermission('learning.monitor'));
        $this->assertFalse($this->user('iaz_staff')->hasPermission('learning.providers.manage'));
        $this->assertSame('Individual trainer offering courses on YTP', config('rbac.roles.training_partner.description'));
        $this->assertFalse(config('rbac.roles.learning_reviewer.requestable'));
        // Learners need no permission (R1): a youth account holds none of the learning permissions.
        $youth = $this->user('youth');
        foreach (array_keys(config('rbac.permissions')) as $p) {
            if (str_starts_with($p, 'learning.')) {
                $this->assertFalse($youth->hasPermission($p), $p);
            }
        }
    }

    // ---- Trainers -------------------------------------------------------------------------------

    public function test_only_training_partners_create_a_trainer_record_and_it_is_approved_at_once(): void
    {
        foreach (['youth', 'employer', 'mentor'] as $role) {
            $this->actingAsFresh($this->user($role))->postJson('/api/v1/learning/provider', ['public_name' => 'Someone'])->assertForbidden();
        }
        $trainer = $this->user('training_partner');
        $this->actingAsFresh($trainer)->getJson('/api/v1/learning/provider')->assertOk()->assertJsonPath('data', null);
        $this->actingAsFresh($trainer)->postJson('/api/v1/learning/provider', ['public_name' => ' '])->assertJsonValidationErrors('public_name');
        $this->actingAsFresh($trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Mwila Phiri Training', 'about' => '  Excel and bookkeeping  '])
            ->assertCreated()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.kind', 'trainer')->assertJsonPath('data.about', 'Excel and bookkeeping');
        $this->actingAsFresh($trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Again'])->assertJsonValidationErrors('public_name');
        $this->actingAsFresh($trainer)->putJson('/api/v1/learning/provider', ['public_name' => 'Mwila Phiri Courses'])->assertOk()->assertJsonPath('data.public_name', 'Mwila Phiri Courses');
        $this->assertSame(['created', 'updated'], LearningProviderEvent::orderBy('created_at')->orderBy('id')->pluck('event')->all());
        $this->assertSame(1, AuditLog::where('action', 'learning.provider.created')->count());

        // Withdrawing and reopening.
        $this->actingAsFresh($trainer)->postJson('/api/v1/learning/provider/withdraw')->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->actingAsFresh($trainer)->putJson('/api/v1/learning/provider', ['public_name' => 'x2'])->assertStatus(422);
        $this->actingAsFresh($trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Mwila Phiri Courses'])->assertCreated()->assertJsonPath('data.status', 'approved');
    }

    public function test_losing_the_training_partner_role_withdraws_the_record(): void
    {
        $trainer = $this->user('training_partner', 'youth');
        $this->actingAsFresh($trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Bwalya Coaching'])->assertCreated();
        app(UserAdministration::class)->setRoles($this->user('super_admin'), $trainer->fresh(), ['youth']);
        $provider = LearningProvider::where('user_id', $trainer->id)->firstOrFail();
        $this->assertSame('withdrawn', $provider->status);
        $this->assertSame('The Training Partner role was removed.', $provider->reason);
        $this->actingAsFresh($trainer)->getJson('/api/v1/learning/provider')->assertForbidden();
    }

    // ---- Organisations --------------------------------------------------------------------------

    public function test_members_only_and_only_owners_or_managers_request(): void
    {
        $this->actingAsFresh($this->user('employer'))->getJson($this->url())->assertNotFound();
        $this->actingAsFresh($this->user('youth'))->getJson($this->url())->assertForbidden();
        $this->actingAsFresh($this->recruiter)->getJson($this->url())->assertOk()
            ->assertJsonPath('data.provider', null)->assertJsonPath('data.your_keys', [])->assertJsonPath('data.you_can_manage', false);
        $this->actingAsFresh($this->recruiter)->postJson($this->url('/provider-request'), ['public_name' => 'Kitwe Skills'])->assertForbidden();

        // A learning manager who is not an owner may ask.
        $this->grant($this->recruiterMember, LearningKeys::MANAGER);
        $this->actingAsFresh($this->recruiter)->postJson($this->url('/provider-request'), ['public_name' => 'Kitwe Skills'])->assertOk()->assertJsonPath('data.provider.status', 'requested');
        $this->actingAsFresh($this->owner)->postJson($this->url('/provider-request'), ['public_name' => 'Kitwe Skills'])->assertJsonValidationErrors('public_name');
        $this->assertSame(1, AuditLog::where('action', 'learning.provider.requested')->count());
    }

    public function test_organisations_must_be_verified_and_not_suspended(): void
    {
        $unverified = $this->organisation('New Trust', false);
        OrganisationMember::create(['organisation_id' => $unverified->id, 'user_id' => $this->owner->id, 'role' => 'owner', 'joined_at' => now()]);
        $this->actingAsFresh($this->owner)->getJson($this->url('', $unverified))->assertOk()
            ->assertJsonPath('data.blocked_reason', 'Only organisations verified by YTP can become learning providers.');
        $this->actingAsFresh($this->owner)->postJson($this->url('/provider-request', $unverified), ['public_name' => 'New Trust'])->assertJsonValidationErrors('public_name');

        // Approval checks again: an organisation suspended after asking cannot be approved.
        $id = $this->requestAsOwner();
        DB::table('organisations')->where('id', $this->org->id)->update(['suspended_at' => now()]);
        $this->actingAsFresh($this->user('iaz_admin'))->postJson("/api/v1/admin/learning/providers/{$id}/approve")->assertStatus(422);
    }

    public function test_staff_approve_refuse_suspend_and_reinstate_with_reasons_and_notices(): void
    {
        $id = $this->requestAsOwner();
        $this->grant($this->recruiterMember, LearningKeys::MANAGER);
        foreach (['youth', 'employer', 'iaz_staff', 'learning_reviewer'] as $role) {
            $this->actingAsFresh($this->user($role))->postJson("/api/v1/admin/learning/providers/{$id}/approve")->assertForbidden();
        }
        $admin = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->getJson('/api/v1/admin/learning/providers?status=requested')->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.organisation.name', 'Kitwe Skills Trust')->assertJsonPath('counts.requested', 1);
        $this->actingAsFresh($admin)->postJson("/api/v1/admin/learning/providers/{$id}/refuse", ['reason' => 'no'])->assertJsonValidationErrors('reason');
        $this->actingAsFresh($admin)->postJson("/api/v1/admin/learning/providers/{$id}/suspend", ['reason' => 'Not active yet.'])->assertStatus(422);
        $this->actingAsFresh($admin)->postJson("/api/v1/admin/learning/providers/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        // The owner and the learning manager are told.
        Notification::assertSentTo([$this->owner, $this->recruiter], OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'learning_provider_approved'
            && $n->workspace === 'employer' && $n->path === "/app/employer/organisations/{$this->org->id}/learning");
        $this->actingAsFresh($admin)->postJson("/api/v1/admin/learning/providers/{$id}/approve")->assertStatus(422);

        $this->actingAsFresh($admin)->postJson("/api/v1/admin/learning/providers/{$id}/suspend", ['reason' => 'Reported content is being checked.'])->assertOk()->assertJsonPath('data.status', 'suspended');
        // The organisation sees the reason, and cannot edit while suspended.
        $this->actingAsFresh($this->owner)->getJson($this->url())->assertJsonPath('data.provider.reason', 'Reported content is being checked.');
        $this->actingAsFresh($this->owner)->putJson($this->url('/provider'), ['public_name' => 'Renamed'])->assertStatus(422);
        $this->actingAsFresh($admin)->postJson("/api/v1/admin/learning/providers/{$id}/reinstate")->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.reason', null);
        Notification::assertSentTo($this->owner, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'learning_provider_reinstated');

        $history = $this->actingAsFresh($admin)->getJson("/api/v1/admin/learning/providers/{$id}")->assertOk()->json('data.history');
        $this->assertSame(['requested', 'approved', 'suspended', 'reinstated'], array_column($history, 'event'));
        foreach (['approved', 'suspended', 'reinstated'] as $action) {
            $this->assertSame(1, AuditLog::where('action', "learning.provider.{$action}")->count(), $action);
        }
    }

    public function test_a_refused_organisation_may_ask_again_and_may_withdraw(): void
    {
        $id = $this->requestAsOwner();
        $this->actingAsFresh($this->user('super_admin'))->postJson("/api/v1/admin/learning/providers/{$id}/refuse", ['reason' => 'Please describe your courses.'])
            ->assertOk()->assertJsonPath('data.status', 'refused');
        Notification::assertSentTo($this->owner, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'learning_provider_refused' && str_contains($n->lines[0], 'Please describe your courses.'));
        $this->actingAsFresh($this->owner)->putJson($this->url('/provider'), ['about' => 'x'])->assertStatus(422);
        $this->actingAsFresh($this->owner)->postJson($this->url('/provider-request'), ['public_name' => 'Kitwe Skills Academy', 'about' => 'Bookkeeping and IT courses.'])
            ->assertOk()->assertJsonPath('data.provider.status', 'requested')->assertJsonPath('data.provider.reason', null);
        $this->actingAsFresh($this->owner)->postJson($this->url('/provider/withdraw'))->assertOk()->assertJsonPath('data.provider.status', 'withdrawn');
        $this->assertSame(1, LearningProvider::count());
    }

    // ---- Keys -----------------------------------------------------------------------------------

    public function test_who_may_give_which_learning_keys(): void
    {
        // No key is implied by ownership or membership.
        $this->assertSame([], app(LearningKeys::class)->keysOf($this->ownerMember));
        // The owner takes the manager key, then gives instructor to the recruiter.
        $this->actingAsFresh($this->owner)->putJson($this->url("/keys/{$this->ownerMember->id}"), ['keys' => [LearningKeys::MANAGER]])->assertOk();
        $this->actingAsFresh($this->owner)->putJson($this->url("/keys/{$this->recruiterMember->id}"), ['keys' => [LearningKeys::INSTRUCTOR]])->assertOk();
        // An owner with the manager key still cannot give themselves the other keys.
        $this->actingAsFresh($this->owner)->putJson($this->url("/keys/{$this->ownerMember->id}"), ['keys' => [LearningKeys::MANAGER, LearningKeys::REPORTING]])->assertForbidden();
        // A recruiter without the manager key gives nothing.
        $other = $this->user('employer');
        $otherMember = OrganisationMember::create(['organisation_id' => $this->org->id, 'user_id' => $other->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $this->actingAsFresh($this->recruiter)->putJson($this->url("/keys/{$otherMember->id}"), ['keys' => [LearningKeys::REPORTING]])->assertForbidden();
        // Only owners give the manager key, even a non-owner manager cannot.
        $this->actingAsFresh($this->owner)->putJson($this->url("/keys/{$this->recruiterMember->id}"), ['keys' => [LearningKeys::MANAGER, LearningKeys::INSTRUCTOR]])->assertOk();
        $this->actingAsFresh($this->recruiter)->putJson($this->url("/keys/{$otherMember->id}"), ['keys' => [LearningKeys::MANAGER]])->assertForbidden();
        $this->actingAsFresh($this->recruiter)->putJson($this->url("/keys/{$otherMember->id}"), ['keys' => [LearningKeys::REPORTING]])->assertOk();
        $this->actingAsFresh($this->recruiter)->putJson($this->url("/keys/{$this->recruiterMember->id}"), ['keys' => [LearningKeys::MANAGER]])->assertForbidden();
        $this->actingAsFresh($this->owner)->putJson($this->url("/keys/{$otherMember->id}"), ['keys' => ['mentorship.admin']])->assertJsonValidationErrors('keys.0');
        $this->assertSame(4, AuditLog::where('action', 'learning.key.changed')->count());

        $list = $this->actingAsFresh($this->recruiter)->getJson($this->url('/keys'))->assertOk();
        $this->assertSame(['learning.manager', 'learning.instructor', 'learning.reporting'], array_column($list->json('keys'), 'key'));
    }

    public function test_learning_and_mentorship_keys_never_overwrite_each_other(): void
    {
        $this->grant($this->ownerMember, Key::ADMIN);
        $this->actingAsFresh($this->owner)->putJson($this->url("/keys/{$this->recruiterMember->id}"), ['keys' => [LearningKeys::MANAGER]])->assertOk();
        // Saving the recruiter's mentorship keys keeps their learning key, and the reverse.
        $this->actingAsFresh($this->owner)->putJson("/api/v1/employer/organisations/{$this->org->id}/mentorship/permissions/{$this->recruiterMember->id}", ['keys' => [Key::REPORTING]])
            ->assertOk()->assertJsonPath('data.keys', [Key::REPORTING]);
        $this->actingAsFresh($this->owner)->getJson($this->url())->assertOk();
        $this->assertSame([LearningKeys::MANAGER, Key::REPORTING], Key::where('organisation_member_id', $this->recruiterMember->id)->orderBy('permission')->pluck('permission')->all());
        $this->actingAsFresh($this->owner)->putJson($this->url("/keys/{$this->recruiterMember->id}"), ['keys' => []])->assertOk()->assertJsonPath('data.keys', []);
        $this->assertSame([Key::REPORTING], Key::where('organisation_member_id', $this->recruiterMember->id)->pluck('permission')->all());
    }

    public function test_revoking_the_manager_key_or_leaving_ends_access_at_once(): void
    {
        $this->grant($this->recruiterMember, LearningKeys::MANAGER);
        $this->actingAsFresh($this->recruiter)->getJson($this->url())->assertJsonPath('data.you_can_manage', true);
        $this->actingAsFresh($this->owner)->putJson($this->url("/keys/{$this->recruiterMember->id}"), ['keys' => []])->assertOk();
        $this->actingAsFresh($this->recruiter)->postJson($this->url('/provider-request'), ['public_name' => 'Kitwe Skills'])->assertForbidden();
        $this->grant($this->recruiterMember, LearningKeys::INSTRUCTOR);
        $this->recruiterMember->delete();
        $this->assertSame(0, Key::where('organisation_member_id', $this->recruiterMember->id)->count());
        $this->actingAsFresh($this->recruiter)->getJson($this->url())->assertNotFound();
    }

    // ---- Categories -----------------------------------------------------------------------------

    public function test_categories_are_seeded_and_maintained_by_staff_only(): void
    {
        $this->assertSame(['Digital skills', 'Work readiness', 'Entrepreneurship', 'Communication', 'Finance basics', 'Technical and trades', 'Wellbeing at work'],
            LearningCategory::ordered()->pluck('name')->all());
        foreach (['youth', 'training_partner', 'iaz_staff', 'learning_reviewer'] as $role) {
            $this->actingAsFresh($this->user($role))->getJson('/api/v1/admin/learning/categories')->assertForbidden();
        }
        $admin = $this->user('iaz_admin');
        $created = $this->actingAsFresh($admin)->postJson('/api/v1/admin/learning/categories', ['name' => 'Agriculture'])->assertCreated()
            ->assertJsonPath('data.slug', 'agriculture')->assertJsonPath('data.active', true)->json('data.id');
        $this->actingAsFresh($admin)->postJson('/api/v1/admin/learning/categories', ['name' => 'Agriculture'])->assertJsonValidationErrors('name');
        $this->actingAsFresh($admin)->putJson("/api/v1/admin/learning/categories/{$created}", ['active' => false, 'sort_order' => 5])->assertOk()->assertJsonPath('data.active', false);
        $this->assertSame(1, AuditLog::where('action', 'learning.category.created')->count());
        $this->assertSame(1, AuditLog::where('action', 'learning.category.updated')->count());
    }

    // ---- Database rules -------------------------------------------------------------------------

    public function test_database_rules_hold(): void
    {
        $trainer = $this->user('training_partner');
        // Exactly one owner.
        $this->assertDatabaseRefuses(fn () => DB::table('learning_providers')->insert(['id' => (string) str()->uuid(), 'public_name' => 'Nobody', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]));
        $this->assertDatabaseRefuses(fn () => DB::table('learning_providers')->insert(['id' => (string) str()->uuid(), 'organisation_id' => $this->org->id, 'user_id' => $trainer->id, 'public_name' => 'Both', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]));
        $this->assertDatabaseRefuses(fn () => DB::table('learning_providers')->insert(['id' => (string) str()->uuid(), 'user_id' => $trainer->id, 'public_name' => 'Bad', 'status' => 'live', 'created_at' => now(), 'updated_at' => now()]));
        // Unknown organisation keys are refused.
        $this->assertDatabaseRefuses(fn () => Key::create(['organisation_member_id' => $this->ownerMember->id, 'permission' => 'learning.everything', 'granted_at' => now()]));

        // History is append-only while the provider exists, and goes with it.
        $this->actingAsFresh($trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Chola Lessons'])->assertCreated();
        $event = LearningProviderEvent::firstOrFail();
        $this->assertDatabaseRefuses(fn () => DB::table('learning_provider_events')->where('id', $event->id)->update(['event' => 'approved']));
        $this->assertDatabaseRefuses(fn () => DB::table('learning_provider_events')->where('id', $event->id)->delete());
        app(AccountDeletionService::class)->delete($trainer);
        $this->assertSame(0, LearningProvider::count());
        $this->assertSame(0, LearningProviderEvent::count());

        // No address, location or contact column.
        foreach (['learning_providers', 'learning_provider_events', 'learning_categories'] as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                $this->assertDoesNotMatchRegularExpression('/address|phone|location|town|province|nrc|birth|gender/', $column, "{$table}.{$column}");
            }
        }
    }

    public function test_a_staff_actor_deleted_later_leaves_history_without_them(): void
    {
        $id = $this->requestAsOwner();
        $admin = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->postJson("/api/v1/admin/learning/providers/{$id}/approve")->assertOk();
        app(AccountDeletionService::class)->delete($admin);
        $this->assertSame([null], LearningProviderEvent::where('event', 'approved')->pluck('actor_id')->all());
        $this->assertNull(LearningProvider::findOrFail($id)->decided_by);
    }

    private function assertDatabaseRefuses(callable $write): void
    {
        try {
            DB::transaction(fn () => $write());
            $this->fail('The database accepted a write it should refuse.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
