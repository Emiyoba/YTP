<?php

namespace Tests\Feature\Talent\Moderation;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Moderation\Models\ModerationIdentityAccess;
use Illuminate\Support\Facades\DB;

/** Checkpoint 4.3 P4a: identity reveal (rule 13, D-075, D-079). */
class IdentityAccessApiTest extends ModerationTestCase
{
    private function pendingAppeal(User $owner, string $wording = 'Reveal word'): array
    {
        $entry = $this->customSkill($owner, $wording);
        $this->restriction($wording);

        return $this->actingAsFresh($owner)->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->assertCreated()->json('data');
    }

    public function test_one_moderator_reveals_with_a_reason_and_gets_names_and_email_only(): void
    {
        $owner = $this->youth();
        $appeal = $this->pendingAppeal($owner);
        $moderator = $this->user('iaz_admin');

        $this->actingAsFresh($moderator)->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/reveal-identity", ['reason' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/reveal-identity", ['reason' => str_repeat('x', 501)])->assertUnprocessable();

        $res = $this->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/reveal-identity", ['reason' => 'Needed to verify a threat report.'])
            ->assertOk()->assertJsonPath('data.case_reference', $appeal['case_reference'])->assertJsonPath('data.notice.notice_status', 'sent');
        $this->assertSame(['first_name' => $owner->first_name, 'last_name' => $owner->last_name, 'email' => $owner->email], $res->json('data.identity'));
        foreach (['id', 'roles', 'phone', 'profile', 'skills', 'status'] as $field) {
            $this->assertArrayNotHasKey($field, $res->json('data.identity'));
        }

        $access = ModerationIdentityAccess::sole();
        $this->assertSame([$moderator->id, 'Needed to verify a threat report.'], [$access->actor_id, $access->reason]);
        $log = AuditLog::where('action', 'moderation.identity_revealed')->sole();
        $this->assertSame($moderator->id, $log->actor_id);
        $this->assertStringNotContainsString('threat', json_encode($log->toArray()));
        $this->assertStringNotContainsString($owner->email, json_encode($log->toArray()));
    }

    public function test_the_queue_and_notice_list_stay_pseudonymous_after_a_reveal(): void
    {
        $owner = $this->youth();
        $appeal = $this->pendingAppeal($owner);
        $this->actingAsFresh($this->user('super_admin'))->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/reveal-identity", [
            'reason' => 'Documented safety concern.', 'delay_notice' => ['basis' => 'safety', 'reason' => 'Ongoing investigation.'],
        ])->assertOk();

        foreach (['/api/v1/admin/moderation/appeals', '/api/v1/admin/moderation/identity-notices'] as $uri) {
            $body = $this->getJson($uri)->assertOk()->getContent();
            $this->assertStringNotContainsString($owner->email, $body, $uri);
            $this->assertStringNotContainsString($owner->first_name, $body, $uri);
            $this->assertStringNotContainsString($owner->id, $body, $uri);
        }
    }

    public function test_own_appeal_deleted_account_and_unauthorised_reveals_are_refused(): void
    {
        $self = $this->user('iaz_admin', 'youth');
        $mine = $this->pendingAppeal($self, 'Own reveal word');
        $this->actingAsFresh($self)->postJson("/api/v1/admin/moderation/appeals/{$mine['id']}/reveal-identity", ['reason' => 'Trying my own case.'])->assertForbidden();

        $gone = $this->pendingAppeal($this->youth(), 'Gone word');
        DB::table('moderation_appeals')->where('id', $gone['id'])->update(['user_id' => null, 'anonymised_at' => now()]);
        $this->actingAsFresh($this->user('super_admin'))->postJson("/api/v1/admin/moderation/appeals/{$gone['id']}/reveal-identity", ['reason' => 'Account review needed.'])
            ->assertStatus(409)->assertJsonPath('message', 'The account no longer exists.');

        foreach (['iaz_catalogue_editor', 'iaz_staff', 'youth', 'client'] as $role) {
            $this->actingAsFresh($this->user($role));
            $this->postJson("/api/v1/admin/moderation/appeals/{$mine['id']}/reveal-identity", ['reason' => 'Not allowed for me.'])->assertForbidden();
            $this->getJson('/api/v1/admin/moderation/identity-notices')->assertForbidden();
        }
        $this->assertSame(0, ModerationIdentityAccess::count());
    }

    public function test_a_delayed_notice_needs_a_basis_and_reason(): void
    {
        $appeal = $this->pendingAppeal($this->youth());
        $this->actingAsFresh($this->user('iaz_admin'));
        $this->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/reveal-identity", ['reason' => 'A documented reason.', 'delay_notice' => ['basis' => 'convenience', 'reason' => 'x']])
            ->assertUnprocessable()->assertJsonValidationErrors('delay_notice.basis');
        $this->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/reveal-identity", ['reason' => 'A documented reason.', 'delay_notice' => ['basis' => 'legal']])
            ->assertUnprocessable()->assertJsonValidationErrors('delay_notice.reason');

        $res = $this->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/reveal-identity", ['reason' => 'A documented reason.', 'delay_notice' => ['basis' => 'legal', 'reason' => 'Court order.']])->assertOk();
        $this->assertSame('delayed', $res->json('data.notice.notice_status'));
        $this->assertSame(now()->addDays(30)->toDateString(), substr($res->json('data.notice.delay_review_due_at'), 0, 10));
        $this->assertSame(1, AuditLog::where('action', 'moderation.identity_notice_delayed')->count());
    }
}
