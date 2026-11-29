<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Talent\Models\Skill;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationIdentityAccess;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Talent\Moderation\ModerationTestCase;

/**
 * Checkpoint 4.3 P4b: AccountDeletionService and the PostgreSQL deletion
 * guard on users (D-078, D-080). The guard is an accidental-bypass guard,
 * not a security boundary.
 */
class AccountDeletionTest extends ModerationTestCase
{
    private function service(): AccountDeletionService
    {
        return app(AccountDeletionService::class);
    }

    /** Runs $write in a savepoint and asserts PostgreSQL refused it with insufficient_privilege. */
    private function assertGuardRefuses(callable $write, string $label): void
    {
        try {
            DB::transaction($write);
            $this->fail("The database allowed: {$label}");
        } catch (QueryException $e) {
            $this->assertSame('42501', $e->getCode(), "{$label}: ".$e->getMessage());
        }
    }

    public function test_the_service_anonymises_moderation_history_and_deletes_the_account(): void
    {
        $owner = $this->youth();
        $entry = $this->customSkill($owner, 'Deleted word');
        $restriction = $this->restriction('Deleted word');
        $exception = $this->exception($entry, $restriction);                      // an active exception (and its granted appeal)
        $other = $this->customSkill($owner, 'Second word');
        $pending = $this->appeal($other, $this->restriction('Second word'));      // a pending appeal
        $sent = ModerationIdentityAccess::create(['appeal_id' => $pending->id, 'reason' => 'Documented reason.', 'created_at' => now(), 'notice_status' => 'sent', 'notified_at' => now()]);
        $delayed = ModerationIdentityAccess::create(['appeal_id' => $pending->id, 'reason' => 'Documented reason.', 'created_at' => now(), 'notice_status' => 'delayed',
            'delay_basis' => 'safety', 'delay_reason' => 'Case.', 'delay_review_due_at' => now()->addDays(30)]);
        $pending->update(['message' => 'Personal message']);
        $bystander = $this->youth();
        $bystanderEntry = $this->customSkill($bystander, 'Deleted word');

        $actor = $this->user('super_admin');
        $this->service()->delete($owner, $actor);

        $this->assertNull(User::find($owner->id));
        $this->assertSame(0, TalentSkill::where('user_id', $owner->id)->count(), 'profile rows cascade');
        $this->assertNotNull(TalentSkill::find($bystanderEntry->id), 'other users are untouched');

        foreach (ModerationAppeal::whereIn('id', [$pending->id, $exception->appeal_id])->get() as $appeal) {
            $this->assertNull($appeal->user_id);
            $this->assertNull($appeal->entry_id);
            $this->assertNull($appeal->message);
            $this->assertNotNull($appeal->anonymised_at);
            $this->assertNotNull($appeal->wording, 'wording snapshot kept as moderation history');
        }
        $this->assertSame('pending', $pending->fresh()->status, 'decisions and statuses kept');
        $this->assertSame(['ended', 'account_deleted', null], [$exception->fresh()->status, $exception->fresh()->end_reason, $exception->fresh()->entry_id]);
        $this->assertSame(['not_deliverable', 'account_deleted'], [$delayed->fresh()->notice_status, $delayed->fresh()->not_deliverable_reason]);
        $this->assertSame('sent', $sent->fresh()->notice_status, 'sent notices keep their record');
        $this->assertSame(2, ContentRestriction::count(), 'restrictions survive');
        $this->assertGreaterThan(200, Skill::count(), 'catalogue survives');

        $logs = AuditLog::whereIn('action', ['identity.account_deleted', 'moderation.appeal_anonymised', 'moderation.exception_ended', 'moderation.identity_notice_not_deliverable'])->get();
        $this->assertSame(['identity.account_deleted' => 1, 'moderation.appeal_anonymised' => 2, 'moderation.exception_ended' => 1, 'moderation.identity_notice_not_deliverable' => 1],
            $logs->countBy('action')->sortKeys()->all());
        $this->assertTrue($logs->every(fn ($l) => $l->actor_id === $actor->id));
        $json = json_encode($logs->toArray());
        foreach (['Personal message', 'Deleted word', $owner->email, $owner->first_name] as $text) {
            $this->assertStringNotContainsString($text, $json);
        }
    }

    public function test_the_guard_refuses_every_deletion_that_bypasses_the_service(): void
    {
        $user = $this->youth();
        $other = $this->youth();

        $this->assertGuardRefuses(fn () => $user->delete(), 'Eloquent delete');
        $this->assertGuardRefuses(fn () => User::whereKey($user->id)->delete(), 'query-builder delete');
        $this->assertGuardRefuses(fn () => User::query()->delete(), 'bulk delete');
        $this->assertGuardRefuses(fn () => DB::statement('DELETE FROM users WHERE id = ?', [$user->id]), 'raw SQL delete');
        $this->assertGuardRefuses(function () use ($user, $other) {
            DB::selectOne("SELECT set_config('ytp.account_deletion', ?, true)", [(string) $other->id]);
            DB::statement('DELETE FROM users WHERE id = ?', [$user->id]);
        }, 'marker for a different user');
        $this->assertGuardRefuses(fn () => DB::statement('TRUNCATE users CASCADE'), 'TRUNCATE');

        $this->assertNotNull(User::find($user->id));
        $this->assertNotNull(User::find($other->id));
    }

    public function test_the_marker_authorises_exactly_one_deletion_and_is_transaction_local(): void
    {
        [$a, $b] = [$this->youth(), $this->youth()];
        $this->service()->delete($a);

        // Cleared at once inside the service: it cannot authorise anything else.
        $this->assertSame('', DB::selectOne("SELECT current_setting('ytp.account_deletion', true) AS v")->v);
        $this->assertGuardRefuses(fn () => DB::statement('DELETE FROM users WHERE id = ?', [$b->id]), 'delete after the service returned');

        // Transaction-local: on a separate connection that really commits, the setting does not survive.
        config(['database.connections.pgsql_marker_probe' => config('database.connections.pgsql')]);
        $probe = DB::connection('pgsql_marker_probe');
        $probe->transaction(function () use ($probe, $b) {
            $probe->selectOne("SELECT set_config('ytp.account_deletion', ?, true)", [(string) $b->id]);
            $this->assertSame((string) $b->id, $probe->selectOne("SELECT current_setting('ytp.account_deletion', true) AS v")->v);
        });
        $this->assertContains($probe->selectOne("SELECT current_setting('ytp.account_deletion', true) AS v")->v, ['', null]);
        $probe->disconnect();
    }

    public function test_the_e2e_command_deletes_only_exact_e2e_domain_accounts(): void
    {
        $e2e = [
            User::factory()->withRoles('youth')->create(['email' => 'run1-a@e2e.ytp.test']),
            User::factory()->withRoles('client')->create(['email' => 'RUN1-B@E2E.YTP.TEST']),
        ];
        $kept = [
            $this->youth(),
            User::factory()->create(['email' => 'someone@sub.e2e.ytp.test']),
            User::factory()->create(['email' => 'someone@e2e.ytp.test.example.org']),
            User::factory()->create(['email' => 'e2e.ytp.test@example.org']),
        ];

        $this->assertSame(0, Artisan::call('ytp:delete-e2e-accounts'));
        $output = trim(Artisan::output());
        $this->assertSame('deleted 2', $output, 'a count only, no personal data');
        foreach ($e2e as $u) {
            $this->assertNull(User::find($u->id));
        }
        foreach ($kept as $u) {
            $this->assertNotNull(User::find($u->id), $u->email);
        }
        $this->assertSame(2, AuditLog::where('action', 'identity.account_deleted')->count());
    }

    public function test_the_e2e_command_refuses_to_run_in_production(): void
    {
        $user = User::factory()->create(['email' => 'prod-check@e2e.ytp.test']);
        $this->app['env'] = 'production';
        try {
            $this->assertSame(1, Artisan::call('ytp:delete-e2e-accounts'));
            $this->assertStringContainsString('Refusing to run in production', Artisan::output());
        } finally {
            $this->app['env'] = 'testing';
        }
        $this->assertNotNull(User::find($user->id));
    }

    public function test_no_account_deletion_endpoint_exists(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            if (in_array('DELETE', $route->methods(), true)) {
                $this->assertDoesNotMatchRegularExpression('#(^|/)(me|users?|account)(/\{[a-z]+\})?$#', $route->uri(), $route->uri());
            }
        }
    }
}
