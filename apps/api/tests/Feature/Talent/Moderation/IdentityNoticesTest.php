<?php

namespace Tests\Feature\Talent\Moderation;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Talent\Moderation\Models\ModerationIdentityAccess;
use App\Modules\Talent\Moderation\Models\ModerationNoticeDelayReview;
use App\Modules\Talent\Moderation\Services\IdentityNoticeReleaser;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Checkpoint 4.3 P4a: owner notices, delays, renewal, automatic release and
 * read-state (rule 16, D-075 items 8, 11–13, D-079).
 */
class IdentityNoticesTest extends ModerationTestCase
{
    /** @return array{0: User, 1: array, 2: User} owner, appeal, moderator */
    private function revealed(?array $delay = null): array
    {
        $owner = $this->youth();
        $entry = $this->customSkill($owner, 'Notice word '.uniqid());
        $this->restriction($entry->custom_name);
        $appeal = $this->actingAsFresh($owner)->postJson("/api/v1/me/talent/skills/{$entry->id}/appeal")->json('data');
        $moderator = $this->user('iaz_admin');
        $this->actingAsFresh($moderator)->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/reveal-identity", array_filter([
            'reason' => 'Documented reason for access.', 'delay_notice' => $delay,
        ]))->assertOk();

        return [$owner, $appeal, $moderator];
    }

    private function ownerNotices(User $owner): array
    {
        return $this->actingAsFresh($owner)->getJson('/api/v1/me/moderation/appeals')->assertOk()->json('data.0.identity_notices');
    }

    public function test_owners_see_sent_notices_with_date_and_case_only(): void
    {
        [$owner, $appeal] = $this->revealed();
        $res = $this->actingAsFresh($owner)->getJson('/api/v1/me/moderation/appeals')->assertOk();
        $this->assertSame([['accessed_on' => now()->toDateString(), 'case_reference' => $appeal['case_reference']]], $res->json('data.0.identity_notices'));
        foreach (['Documented reason', 'actor', 'reason', 'delay', 'iaz_admin'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $res->getContent());
        }
    }

    public function test_a_delayed_notice_is_invisible_to_the_owner_until_released(): void
    {
        [$owner, , $moderator] = $this->revealed(['basis' => 'safety', 'reason' => 'Ongoing safety case.']);
        $this->assertSame([], $this->ownerNotices($owner));
        $this->assertStringNotContainsString('safety', $this->getJson('/api/v1/me/moderation/appeals')->getContent());
        $this->assertSame(0, $this->getJson('/api/v1/me/moderation/summary')->json('data.unseen'));

        $id = ModerationIdentityAccess::sole()->id;
        $this->actingAsFresh($moderator)->postJson("/api/v1/admin/moderation/identity-notices/{$id}/release")->assertOk()->assertJsonPath('data.release_type', 'moderator');
        $this->postJson("/api/v1/admin/moderation/identity-notices/{$id}/release")->assertStatus(409);
        $this->assertCount(1, $this->ownerNotices($owner));
        $this->assertSame(1, AuditLog::where('action', 'moderation.identity_notice_sent')->count());
    }

    public function test_renewal_only_before_the_deadline_with_a_fresh_justification(): void
    {
        [, , $moderator] = $this->revealed(['basis' => 'legal', 'reason' => 'Court order.']);
        $access = ModerationIdentityAccess::sole();

        $this->travel(29)->days();
        $this->actingAsFresh($moderator)->postJson("/api/v1/admin/moderation/identity-notices/{$access->id}/renew", ['basis' => 'legal'])
            ->assertUnprocessable()->assertJsonValidationErrors('justification');
        $this->postJson("/api/v1/admin/moderation/identity-notices/{$access->id}/renew", ['basis' => 'legal', 'justification' => 'Order still in force.'])->assertOk();
        $review = ModerationNoticeDelayReview::sole();
        $this->assertTrue($review->next_review_due_at->equalTo($access->fresh()->delay_review_due_at));
        $this->assertSame(now()->addDays(30)->toDateString(), $access->fresh()->delay_review_due_at->toDateString());
        $this->assertSame(1, AuditLog::where('action', 'moderation.identity_notice_delay_renewed')->count());
        $this->assertStringNotContainsString('Order still', json_encode(AuditLog::where('action', 'moderation.identity_notice_delay_renewed')->sole()->toArray()));

        $this->travel(30)->days(); // at/after the new deadline
        $this->postJson("/api/v1/admin/moderation/identity-notices/{$access->id}/renew", ['basis' => 'legal', 'justification' => 'Too late.'])->assertStatus(409);
    }

    public function test_automatic_release_at_the_deadline_is_idempotent_across_command_and_backstop(): void
    {
        [$owner] = $this->revealed(['basis' => 'safety', 'reason' => 'Safety case.']);
        $id = ModerationIdentityAccess::sole()->id;

        $this->travel(29)->days();
        Artisan::call('ytp:release-overdue-identity-notices');
        $this->assertSame('delayed', ModerationIdentityAccess::findOrFail($id)->notice_status, 'not yet due');

        $this->travel(2)->days();
        $releaser = app(IdentityNoticeReleaser::class);
        $this->assertTrue($releaser->releaseOne($id));
        $this->assertFalse($releaser->releaseOne($id), 'a second (overlapping or repeated) run changes nothing');
        Artisan::call('ytp:release-overdue-identity-notices');
        $this->assertStringContainsString('Released 0', Artisan::output());
        $this->assertCount(1, $this->ownerNotices($owner)); // read-time backstop runs here too

        $access = ModerationIdentityAccess::findOrFail($id);
        $this->assertSame(['sent', 'automatic', null], [$access->notice_status, $access->release_type, $access->released_by]);
        $this->assertSame(1, AuditLog::where('action', 'moderation.identity_notice_auto_released')->count());
        $this->assertSame('delay_review_expired', AuditLog::where('action', 'moderation.identity_notice_auto_released')->sole()->metadata['reason']);
    }

    public function test_the_read_time_backstop_releases_without_the_scheduler(): void
    {
        [$owner] = $this->revealed(['basis' => 'legal', 'reason' => 'Order.']);
        $this->travel(31)->days();
        $this->assertSame(1, $this->actingAsFresh($owner)->getJson('/api/v1/me/moderation/summary')->json('data.unseen'));
        $this->assertSame('sent', ModerationIdentityAccess::sole()->notice_status);
        $this->getJson('/api/v1/me/moderation/summary');
        $this->assertSame(1, AuditLog::where('action', 'moderation.identity_notice_auto_released')->count());
    }

    public function test_a_renewed_delay_is_not_released_and_deleted_accounts_become_not_deliverable(): void
    {
        // Both delays start now (deadline: day 30).
        [, $appeal1, $moderator] = $this->revealed(['basis' => 'legal', 'reason' => 'Order.']);
        [, $appeal2] = $this->revealed(['basis' => 'safety', 'reason' => 'Case.']);
        $renewed = ModerationIdentityAccess::where('appeal_id', $appeal1['id'])->sole();
        $gone = ModerationIdentityAccess::where('appeal_id', $appeal2['id'])->sole();
        DB::table('moderation_appeals')->where('id', $appeal2['id'])->update(['user_id' => null, 'anonymised_at' => now()]);

        $this->travel(20)->days(); // renew the first: its new deadline is day 50
        $this->actingAsFresh($moderator)->postJson("/api/v1/admin/moderation/identity-notices/{$renewed->id}/renew", ['basis' => 'legal', 'justification' => 'Still needed.'])->assertOk();

        $this->travel(11)->days(); // day 31: the second is overdue, the renewed one is not
        Artisan::call('ytp:release-overdue-identity-notices');
        $this->assertSame('delayed', $renewed->fresh()->notice_status, 'a renewed delay is not released');
        $gone = $gone->fresh();
        $this->assertSame(['not_deliverable', 'account_deleted'], [$gone->notice_status, $gone->not_deliverable_reason]);
        $this->assertSame(1, AuditLog::where('action', 'moderation.identity_notice_not_deliverable')->count());
    }

    public function test_read_state_is_owner_only_idempotent_and_accurate(): void
    {
        [$owner, $appeal, $moderator] = $this->revealed();
        $this->actingAsFresh($moderator)->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/uphold", ['decision_note_for_owner' => 'Not permitted.'])->assertOk();

        $this->travel(2)->seconds(); // the owner opens the list after these were recorded

        $other = $this->youth();
        $otherAsOf = $this->actingAsFresh($other)->getJson('/api/v1/me/moderation/appeals')->json('as_of');
        $this->postJson('/api/v1/me/moderation/notices/seen', ['as_of' => $otherAsOf])->assertOk()->assertJsonPath('data.unseen', 0);

        $this->actingAsFresh($owner);
        $this->assertSame(2, $this->getJson('/api/v1/me/moderation/summary')->json('data.unseen'), 'one decision and one identity notice; another user\'s POST changed nothing');
        $list = $this->getJson('/api/v1/me/moderation/appeals')->assertOk();
        $this->assertSame(2, $list->json('unseen'), 'GET never changes read state');
        $asOf = $list->json('as_of');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $asOf);

        $this->postJson('/api/v1/me/moderation/notices/seen', ['as_of' => $asOf])->assertOk()->assertJsonPath('data.unseen', 0);
        $this->postJson('/api/v1/me/moderation/notices/seen', ['as_of' => $asOf])->assertOk()->assertJsonPath('data.unseen', 0);
        $this->assertSame(0, $this->getJson('/api/v1/me/moderation/summary')->json('data.unseen'));
        $body = $this->postJson('/api/v1/me/moderation/notices/seen', ['as_of' => $asOf])->getContent();
        $this->assertSame('{"data":{"unseen":0}}', $body, 'nothing internal in the read-state API');

        $this->get('/api/v1/me/moderation/notices/seen')->assertStatus(405);
        $this->freshRequestGuards();
        $this->flushSession();
        $this->postJson('/api/v1/me/moderation/notices/seen', ['as_of' => $asOf])->assertUnauthorized();
    }

    public function test_as_of_is_required_and_strictly_validated(): void
    {
        $owner = $this->youth();
        $this->actingAs($owner);
        foreach ([null, '', 'yesterday', '2026-11-29 10:00:00', '2026-11-29T10:00:00+02:00', '2026-13-40T99:00:00Z', ['x']] as $bad) {
            $this->postJson('/api/v1/me/moderation/notices/seen', ['as_of' => $bad])->assertUnprocessable()->assertJsonValidationErrors('as_of');
        }
        $future = now()->addMinute()->utc()->format('Y-m-d\TH:i:s\Z');
        $this->postJson('/api/v1/me/moderation/notices/seen', ['as_of' => $future])->assertUnprocessable()->assertJsonValidationErrors('as_of');
    }

    public function test_a_notice_released_after_the_list_was_built_stays_unread(): void
    {
        [$owner, , $moderator] = $this->revealed(['basis' => 'legal', 'reason' => 'Order.']);
        $this->travel(2)->seconds();

        // The owner loads the list: the delayed notice is not in it.
        $list = $this->actingAsFresh($owner)->getJson('/api/v1/me/moderation/appeals')->assertOk();
        $this->assertSame([], $list->json('data.0.identity_notices'));
        $asOf = $list->json('as_of');

        // Timing gap: a moderator releases it before the owner's "seen" POST arrives.
        $this->actingAsFresh($moderator)->postJson('/api/v1/admin/moderation/identity-notices/'.ModerationIdentityAccess::sole()->id.'/release')->assertOk();

        $this->actingAsFresh($owner)->postJson('/api/v1/me/moderation/notices/seen', ['as_of' => $asOf])->assertOk()->assertJsonPath('data.unseen', 1);
        $this->assertNull(ModerationIdentityAccess::sole()->owner_seen_at, 'never shown, so never marked seen');

        // Seen once a list containing it was built.
        $this->travel(2)->seconds();
        $asOf2 = $this->getJson('/api/v1/me/moderation/appeals')->json('as_of');
        $this->postJson('/api/v1/me/moderation/notices/seen', ['as_of' => $asOf2])->assertOk()->assertJsonPath('data.unseen', 0);
    }

    public function test_a_decision_or_automatic_release_after_as_of_stays_unread(): void
    {
        [$owner, $appeal, $moderator] = $this->revealed(['basis' => 'safety', 'reason' => 'Case.']);
        $this->travel(30)->days();
        $this->travel(-1)->minutes(); // just before the 30-day deadline
        $asOf = $this->actingAsFresh($owner)->getJson('/api/v1/me/moderation/appeals')->json('as_of');

        // Same timing gap via a decision and via the scheduler.
        $this->actingAsFresh($moderator)->postJson("/api/v1/admin/moderation/appeals/{$appeal['id']}/uphold")->assertOk();
        $this->travel(2)->minutes();
        Artisan::call('ytp:release-overdue-identity-notices');
        $this->assertSame('sent', ModerationIdentityAccess::sole()->notice_status);

        $this->actingAsFresh($owner)->postJson('/api/v1/me/moderation/notices/seen', ['as_of' => $asOf])->assertOk()->assertJsonPath('data.unseen', 2);
    }
}
