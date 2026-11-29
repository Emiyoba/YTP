<?php

namespace Tests\Feature\Talent\Moderation;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationRedactionRequest;
use App\Modules\Talent\Moderation\Services\ModerationRedactions;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Checkpoint 4.3 P5 (D-081): the two-person redaction workflow through the
 * API: permissions, separation of duties, Q1–Q8, scope and audit.
 */
class RedactionApiTest extends ModerationTestCase
{
    private const BASE = '/api/v1/admin/moderation';

    private const WORDING = 'Redactable Phrase';

    /** @return array{0: User, 1: ModerationAppeal, 2: ContentRestriction} owner, decided appeal, restriction */
    private function decidedAppeal(string $status = 'upheld', ?User $owner = null, string $wording = self::WORDING): array
    {
        $owner ??= $this->youth();
        $entry = $this->customSkill($owner, $wording);
        $restriction = $this->restriction($wording);

        return [$owner, $this->appeal($entry, $restriction, $status), $restriction];
    }

    private function requestRedaction(User $actor, ModerationAppeal $appeal, string $rationale = 'Court order received for this case.'): TestResponse
    {
        return $this->actingAs($actor)->postJson(self::BASE."/appeals/{$appeal->id}/redaction-requests", [
            'redaction_reason' => 'legal_requirement', 'request_rationale' => $rationale,
        ]);
    }

    private function decide(User $actor, string $requestId, string $action, string $rationale = 'Verified the legal basis for removal.'): TestResponse
    {
        return $this->actingAs($actor)->postJson(self::BASE."/redaction-requests/{$requestId}/{$action}", ['rationale' => $rationale]);
    }

    public function test_a_request_alone_changes_nothing_and_a_different_super_admin_approves(): void
    {
        [$owner, $appeal, $restriction] = $this->decidedAppeal();
        $requester = $this->user('iaz_admin');
        $approver = $this->user('super_admin');
        $termKey = $appeal->term_key;

        $created = $this->requestRedaction($requester, $appeal)->assertCreated()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.wording_redacted', false)
            ->assertJsonPath('data.approval_available', true)->json('data');
        $this->assertSame(self::WORDING, $appeal->fresh()->wording, 'a request alone changes nothing');
        $this->assertStringNotContainsString(self::WORDING, json_encode($created));

        $this->decide($approver, $created['id'], 'approve')->assertOk()
            ->assertJsonPath('data.status', 'approved')->assertJsonPath('data.wording_redacted', true)
            ->assertJsonPath('data.decided_by.id', $approver->id);

        $fresh = $appeal->fresh();
        $this->assertNull($fresh->wording);
        $this->assertNull($fresh->term_key);
        $this->assertNotNull($fresh->redacted_at);
        $this->assertSame($created['id'], $fresh->redaction_request_id);
        $this->assertSame('upheld', $fresh->status, 'decisions are kept');

        // Snapshot only (Q5): the owner's entry and the restriction keep the wording.
        $this->assertDatabaseHas('talent_skills', ['id' => $appeal->entry_id, 'custom_name' => self::WORDING]);
        $this->assertSame($termKey, $restriction->fresh()->term_key);

        // Owner view (Q6): shown as redacted, no new unread notice.
        $this->actingAs($owner)->getJson('/api/v1/me/moderation/appeals')->assertOk()
            ->assertJsonPath('data.0.wording', null)->assertJsonPath('data.0.wording_redacted', true);
        $this->actingAs($owner)->getJson('/api/v1/me/moderation/summary')->assertJsonPath('data.unseen', 1, 'only the original decision is unread');

        // Moderator view.
        $this->actingAs($requester)->getJson(self::BASE.'/appeals?status=upheld')->assertOk()
            ->assertJsonPath('data.0.wording', null)->assertJsonPath('data.0.wording_redacted', true);
    }

    public function test_exception_hashes_are_unchanged_by_redaction(): void
    {
        $owner = $this->youth();
        $entry = $this->customSkill($owner, self::WORDING);
        $exception = $this->exception($entry, $this->restriction(self::WORDING));
        $hash = $exception->wording_hmac;
        $appeal = ModerationAppeal::find($exception->appeal_id);

        $id = $this->requestRedaction($this->user('iaz_admin'), $appeal)->assertCreated()->json('data.id');
        $this->decide($this->user('super_admin'), $id, 'approve')->assertOk();

        $this->assertSame($hash, $exception->fresh()->wording_hmac);
        $this->assertSame('active', $exception->fresh()->status);
    }

    public function test_separation_of_duties_and_permissions(): void
    {
        [$owner, $appeal] = $this->decidedAppeal();
        $superRequester = $this->user('super_admin');
        $other = $this->user('super_admin');
        $id = $this->requestRedaction($superRequester, $appeal)->assertCreated()->json('data.id');

        $this->decide($superRequester, $id, 'approve')->assertForbidden();   // own request, even as super_admin
        $this->decide($superRequester, $id, 'reject')->assertForbidden();
        $this->decide($this->user('iaz_admin'), $id, 'approve')->assertForbidden(); // lacks moderation.redaction.approve
        $this->decide($this->user('iaz_admin'), $id, 'reject')->assertForbidden();
        foreach (['iaz_catalogue_editor', 'youth', 'iaz_staff'] as $role) {
            $u = $this->user($role);
            $this->requestRedaction($u, $appeal)->assertForbidden();
            $this->actingAs($u)->getJson(self::BASE.'/redaction-requests')->assertForbidden();
            $this->decide($u, $id, 'approve')->assertForbidden();
        }
        $this->decide($owner, $id, 'approve')->assertForbidden();
        $this->assertSame('pending', ModerationRedactionRequest::find($id)->status);
        $this->assertSame(self::WORDING, $appeal->fresh()->wording);

        $this->decide($other, $id, 'approve')->assertOk();

        // Guests (checked last: forgetting the guards ends the signed-in session for this test).
        app('auth')->forgetGuards();
        $this->postJson(self::BASE."/redaction-requests/{$id}/approve", ['rationale' => 'Verified the legal basis.'])->assertUnauthorized();
        $this->postJson(self::BASE."/appeals/{$appeal->id}/redaction-requests", ['redaction_reason' => 'legal_requirement', 'request_rationale' => 'Court order received.'])->assertUnauthorized();
        $this->getJson(self::BASE.'/redaction-requests')->assertUnauthorized();
    }

    public function test_pending_and_own_appeals_are_refused(): void
    {
        // Q1: a pending appeal must be decided first.
        $owner = $this->youth();
        $pending = $this->appeal($this->customSkill($owner, 'Pending Phrase'), $this->restriction('Pending Phrase'));
        $this->requestRedaction($this->user('iaz_admin'), $pending)->assertConflict();

        // Q2: a moderator cannot request redaction of their own appeal ...
        $moderatorOwner = $this->user('iaz_admin', 'youth');
        [, $own] = $this->decidedAppeal('upheld', $moderatorOwner);
        $this->requestRedaction($moderatorOwner, $own)->assertForbidden();

        // ... and a super_admin cannot decide a redaction of their own appeal.
        $superOwner = $this->user('super_admin', 'youth');
        $entry = $this->customSkill($superOwner, 'Another Phrase');
        $theirs = $this->appeal($entry, $this->restriction('Another Phrase'), 'upheld');
        $id = $this->requestRedaction($this->user('iaz_admin'), $theirs)->assertCreated()->json('data.id');
        $this->decide($superOwner, $id, 'approve')->assertForbidden();
        $this->decide($superOwner, $id, 'reject')->assertForbidden();
        $this->assertSame('pending', ModerationRedactionRequest::find($id)->status);
        $this->assertSame(0, ModerationRedactionRequest::where('appeal_id', $own->id)->count());
    }

    public function test_one_pending_request_redacted_appeals_and_final_decisions(): void
    {
        [, $appeal] = $this->decidedAppeal();
        $requester = $this->user('iaz_admin');
        $approver = $this->user('super_admin');
        $id = $this->requestRedaction($requester, $appeal)->assertCreated()->json('data.id');

        $this->requestRedaction($this->user('iaz_admin'), $appeal)->assertConflict();       // Q3: one pending
        $this->decide($approver, $id, 'approve')->assertOk();
        $this->decide($this->user('super_admin'), $id, 'approve')->assertConflict();       // final
        $this->decide($this->user('super_admin'), $id, 'reject')->assertConflict();
        $this->actingAs($requester)->postJson(self::BASE."/redaction-requests/{$id}/cancel")->assertConflict();
        $this->requestRedaction($requester, $appeal)->assertConflict();                     // already redacted
    }

    public function test_reject_keeps_the_snapshot_and_cancel_is_requester_only(): void
    {
        [, $appeal] = $this->decidedAppeal();
        $requester = $this->user('iaz_admin');
        $id = $this->requestRedaction($requester, $appeal)->assertCreated()->json('data.id');
        $this->decide($this->user('super_admin'), $id, 'reject')->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame(self::WORDING, $appeal->fresh()->wording);
        $this->assertNull($appeal->fresh()->redacted_at);

        $id2 = $this->requestRedaction($requester, $appeal)->assertCreated()->json('data.id');
        $this->actingAs($this->user('iaz_admin'))->postJson(self::BASE."/redaction-requests/{$id2}/cancel")->assertForbidden();
        $this->actingAs($this->user('super_admin'))->postJson(self::BASE."/redaction-requests/{$id2}/cancel")->assertForbidden();
        $this->actingAs($requester)->postJson(self::BASE."/redaction-requests/{$id2}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->actingAs($requester)->postJson(self::BASE."/redaction-requests/{$id2}/cancel")->assertConflict();
        $this->assertSame(self::WORDING, $appeal->fresh()->wording);
    }

    public function test_validation_and_rationale_screening(): void
    {
        [, $appeal] = $this->decidedAppeal();
        $requester = $this->user('iaz_admin');
        $this->actingAs($requester)->postJson(self::BASE."/appeals/{$appeal->id}/redaction-requests", ['redaction_reason' => 'other', 'request_rationale' => 'A valid rationale here.'])
            ->assertUnprocessable()->assertJsonValidationErrors('redaction_reason');
        $this->requestRedaction($requester, $appeal, 'short')->assertUnprocessable()->assertJsonValidationErrors('request_rationale');
        $this->requestRedaction($requester, $appeal, str_repeat('x', 501))->assertUnprocessable();

        foreach (['It said redactable phrase.', 'It said R-E-D-A-C-T-A-B-L-E P.H.R.A.S.E', 'Quoted: "REDACTABLE PHRASE"'] as $copy) {
            $response = $this->requestRedaction($requester, $appeal, $copy)->assertUnprocessable()->assertJsonValidationErrors('request_rationale');
            $this->assertStringNotContainsStringIgnoringCase('redactable', $response->getContent(), 'the error never echoes the wording');
        }
        $this->assertSame(0, ModerationRedactionRequest::count());

        $id = $this->requestRedaction($requester, $appeal)->assertCreated()->json('data.id');
        $this->decide($this->user('super_admin'), $id, 'approve', 'Approved: redactable phrase must go.')
            ->assertUnprocessable()->assertJsonValidationErrors('rationale');
        $this->decide($this->user('super_admin'), $id, 'approve', 'short')->assertUnprocessable();
        $this->assertSame('pending', ModerationRedactionRequest::find($id)->status);
    }

    public function test_audit_entries_and_no_copy_of_the_wording(): void
    {
        [, $appeal] = $this->decidedAppeal();
        $requester = $this->user('iaz_admin');
        $approver = $this->user('super_admin');
        $a = $this->requestRedaction($requester, $appeal)->json('data.id');
        $this->decide($approver, $a, 'reject')->assertOk();
        $b = $this->requestRedaction($requester, $appeal)->json('data.id');
        $this->actingAs($requester)->postJson(self::BASE."/redaction-requests/{$b}/cancel")->assertOk();
        $c = $this->requestRedaction($requester, $appeal)->json('data.id');
        $this->decide($approver, $c, 'approve')->assertOk();

        $expected = [
            [$a, 'moderation.redaction_requested', $requester->id], [$a, 'moderation.redaction_rejected', $approver->id],
            [$b, 'moderation.redaction_requested', $requester->id], [$b, 'moderation.redaction_cancelled', $requester->id],
            [$c, 'moderation.redaction_requested', $requester->id], [$c, 'moderation.redaction_approved', $approver->id],
        ];
        foreach ($expected as [$id, $action, $actor]) {
            $this->assertSame(1, AuditLog::where('subject_id', $id)->where('action', $action)->where('actor_id', $actor)->count(), "{$action} for {$id}");
        }
        $this->assertSame(6, AuditLog::where('action', 'like', 'moderation.redaction_%')->count());

        $everything = json_encode(AuditLog::where('action', 'like', 'moderation.redaction_%')->get()->toArray())
            .json_encode(DB::table('moderation_redaction_requests')->get()->toArray());
        $this->assertStringNotContainsStringIgnoringCase(self::WORDING, $everything);
    }

    public function test_list_is_for_moderators_shows_approval_availability_and_no_identity(): void
    {
        [$owner, $appeal] = $this->decidedAppeal();
        $onlySuper = $this->user('super_admin');
        $id = $this->requestRedaction($onlySuper, $appeal)->assertCreated()->assertJsonPath('data.approval_available', false)->json('data.id');

        $admin = $this->user('iaz_admin');
        $list = $this->actingAs($admin)->getJson(self::BASE.'/redaction-requests')->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.case_reference', $appeal->case_reference)
            ->assertJsonPath('data.0.approval_available', false);
        foreach ([self::WORDING, $owner->email, $owner->first_name, $owner->id] as $secret) {
            $this->assertStringNotContainsString($secret, $list->getContent());
        }

        $this->user('super_admin');
        $this->actingAs($admin)->getJson(self::BASE.'/redaction-requests')->assertJsonPath('data.0.approval_available', true);
        $this->actingAs($admin)->getJson(self::BASE.'/redaction-requests?status=approved')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admin)->getJson(self::BASE.'/redaction-requests?status=bogus')->assertUnprocessable();
    }

    public function test_non_uuid_and_unknown_ids_are_404(): void
    {
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->postJson(self::BASE.'/appeals/not-a-uuid/redaction-requests', [])->assertNotFound();
        $this->actingAs($admin)->postJson(self::BASE.'/redaction-requests/not-a-uuid/approve', [])->assertNotFound();
        $this->decide($admin, '00000000-0000-0000-0000-000000000000', 'approve')->assertNotFound();
        $this->actingAs($admin)->postJson(self::BASE.'/appeals/00000000-0000-0000-0000-000000000000/redaction-requests', [
            'redaction_reason' => 'legal_requirement', 'request_rationale' => 'Court order received for this case.',
        ])->assertNotFound();
    }

    /**
     * Simulates a lost race: the request step meets $error. Bound ONCE, before
     * any HTTP call, because a route caches its controller (and service) for
     * the rest of the test.
     */
    private function failingRequests(): object
    {
        $fake = new class(app(AuditLogger::class)) extends ModerationRedactions
        {
            public ?\Throwable $error = null;

            protected function createRequest(User $actor, string $appealId, string $reason, string $rationale): ModerationRedactionRequest
            {
                throw $this->error;
            }
        };
        $this->app->instance(ModerationRedactions::class, $fake);

        return $fake;
    }

    public function test_a_lost_race_on_the_pending_index_is_409_and_other_database_errors_stay_500(): void
    {
        [, $appeal] = $this->decidedAppeal();
        $requester = $this->user('iaz_admin');
        app(ModerationRedactions::class)->request($requester, $appeal->id, 'legal_requirement', 'Court order received for this case.');
        $capture = function (callable $write): QueryException {
            try {
                DB::transaction($write);
            } catch (QueryException $e) {
                return $e;
            }
            $this->fail('expected a database error');
        };
        $pendingClash = $capture(function () use ($requester, $appeal) {
            DB::selectOne("SELECT set_config('ytp.redaction_actor', ?, true)", [$requester->id]);
            DB::table('moderation_redaction_requests')->insert([
                'id' => (string) Str::uuid(), 'appeal_id' => $appeal->id, 'requested_by' => $requester->id,
                'redaction_reason' => 'legal_requirement', 'request_rationale' => 'A competing request.', 'requested_at' => now(), 'status' => 'pending',
            ]);
        });
        $otherClash = $capture(fn () => DB::table('content_restrictions')->insert([
            'id' => (string) Str::uuid(), 'kind' => 'skill', 'term_key' => 'redactable phrase', 'reason' => 'other', 'status' => 'active', 'restricted_at' => now(),
        ]));
        $refused = $capture(fn () => DB::table('moderation_redaction_requests')->delete());
        $other = $this->decidedAppeal('upheld', null, 'Second Phrase')[1];

        $fake = $this->failingRequests();
        $fake->error = $pendingClash;
        $this->requestRedaction($requester, $other)->assertConflict()
            ->assertJsonPath('message', 'A redaction request is already pending for this review.');

        foreach ([$otherClash, $refused] as $error) {
            $fake->error = $error;
            $this->requestRedaction($requester, $other)->assertServerError();
        }
        $this->assertSame(0, ModerationRedactionRequest::where('appeal_id', $other->id)->count());
    }

    public function test_appellant_account_deletion_keeps_a_pending_request_decidable(): void
    {
        [$owner, $appeal] = $this->decidedAppeal();
        $id = $this->requestRedaction($this->user('iaz_admin'), $appeal)->assertCreated()->json('data.id');
        app(AccountDeletionService::class)->delete($owner->fresh());

        $this->assertNull($appeal->fresh()->user_id);
        $this->decide($this->user('super_admin'), $id, 'approve')->assertOk();
        $this->assertNull($appeal->fresh()->wording);
    }
}
