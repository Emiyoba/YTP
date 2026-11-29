<?php

namespace Tests\Feature\Talent\Moderation;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationRedactionRequest;
use App\Modules\Talent\Moderation\Services\ModerationRedactions;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Checkpoint 4.3 P5 (D-081): the PostgreSQL redaction safeguards, tested by
 * going around the service. Commit-time checks are forced with
 * SET CONSTRAINTS … IMMEDIATE, because RefreshDatabase never commits.
 * These guards stop ACCIDENTAL bypasses; they are not a security boundary.
 */
class RedactionDatabaseGuardTest extends ModerationTestCase
{
    private const CHECKS = 'moderation_redaction_requests_consistency, moderation_appeals_redaction_consistency';

    private function service(): ModerationRedactions
    {
        return app(ModerationRedactions::class);
    }

    private function decidedAppeal(?User $owner = null, string $wording = 'Guarded Phrase'): ModerationAppeal
    {
        $entry = $this->customSkill($owner ?? $this->youth(), $wording);

        return $this->appeal($entry, $this->restriction($wording), 'upheld');
    }

    private function newRequest(User $requester, ModerationAppeal $appeal): ModerationRedactionRequest
    {
        return $this->service()->request($requester, $appeal->id, 'legal_requirement', 'Court order received for this case.');
    }

    private function markers(?User $actor, ?string $decision = null): void
    {
        DB::selectOne("SELECT set_config('ytp.redaction_actor', ?, true)", [(string) $actor?->id]);
        DB::selectOne("SELECT set_config('ytp.redaction_decision', ?, true)", [(string) $decision]);
    }

    private function force(): void
    {
        DB::statement('SET CONSTRAINTS '.self::CHECKS.' IMMEDIATE');
        DB::statement('SET CONSTRAINTS '.self::CHECKS.' DEFERRED');
    }

    private function audit(string $action, User $actor, string $requestId): void
    {
        app(AuditLogger::class)->record($action, $actor, ModerationRedactionRequest::find($requestId));
    }

    private function decideDirectly(string $requestId, User $decider, string $status = 'approved'): void
    {
        DB::table('moderation_redaction_requests')->where('id', $requestId)->update([
            'status' => $status, 'decided_by' => $decider->id, 'decided_at' => now(), 'decision_rationale' => 'Direct decision for the test.',
        ]);
    }

    private function redactDirectly(ModerationAppeal $appeal, string $requestId): void
    {
        DB::table('moderation_appeals')->where('id', $appeal->id)->update([
            'wording' => null, 'term_key' => null, 'redacted_at' => now(), 'redaction_request_id' => $requestId,
        ]);
    }

    /** Runs $write plus the forced commit-time checks in a savepoint; the database must refuse it. */
    private function assertRefused(callable $write, string $label, array $codes = ['42501']): void
    {
        try {
            DB::transaction(function () use ($write) {
                $write();
                $this->force();
            });
            $this->fail("The database allowed: {$label}");
        } catch (QueryException $e) {
            $this->assertContains($e->getCode(), $codes, "{$label}: ".$e->getMessage());
        }
    }

    // 1
    public function test_rejected_request_a_then_approved_request_b_for_the_same_appeal(): void
    {
        $appeal = $this->decidedAppeal();
        $requester = $this->user('iaz_admin');
        $approver = $this->user('super_admin');

        $a = $this->newRequest($requester, $appeal);
        $this->service()->reject($approver, $a->id, 'Legal basis not established.');
        $b = $this->newRequest($requester, $appeal);
        $this->service()->approve($approver, $b->id, 'Legal basis verified for removal.');
        $this->force();

        $this->assertSame('rejected', $a->fresh()->status);
        $this->assertSame('approved', $b->fresh()->status);
        $this->assertSame($b->id, $appeal->fresh()->redaction_request_id);
        $this->assertSame(1, ModerationRedactionRequest::where('appeal_id', $appeal->id)->where('status', 'approved')->count());
    }

    // 2
    public function test_cancelled_request_a_then_new_request_b_is_approved(): void
    {
        $appeal = $this->decidedAppeal();
        $requester = $this->user('iaz_admin');
        $a = $this->newRequest($requester, $appeal);
        $this->service()->cancel($requester, $a->id);
        $b = $this->newRequest($requester, $appeal);
        $this->assertSame('pending', $b->fresh()->status);
        $this->service()->approve($this->user('super_admin'), $b->id, 'Legal basis verified for removal.');
        $this->force();

        $this->assertSame('cancelled', $a->fresh()->status);
        $this->assertSame($b->id, $appeal->fresh()->redaction_request_id);
    }

    // 3 (with 6: the audit entries)
    public function test_approval_and_redaction_in_one_transaction_pass_the_commit_checks(): void
    {
        $appeal = $this->decidedAppeal();
        $requester = $this->user('iaz_admin');
        $approver = $this->user('super_admin');
        DB::transaction(function () use ($requester, $approver, $appeal) {
            $request = $this->newRequest($requester, $appeal);
            $this->service()->approve($approver, $request->id, 'Legal basis verified for removal.');
            $this->force();
        });
        $request = ModerationRedactionRequest::where('appeal_id', $appeal->id)->sole();
        $this->assertSame($request->id, $appeal->fresh()->redaction_request_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.redaction_requested', 'subject_id' => $request->id, 'actor_id' => $requester->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.redaction_approved', 'subject_id' => $request->id, 'actor_id' => $approver->id]);
    }

    // 4
    public function test_an_approved_request_without_its_redaction_is_refused(): void
    {
        $appeal = $this->decidedAppeal();
        $approver = $this->user('super_admin');
        $request = $this->newRequest($this->user('iaz_admin'), $appeal);

        $this->assertRefused(function () use ($request, $approver) {
            $this->markers($approver, $request->id);
            $this->decideDirectly($request->id, $approver);
            $this->audit('moderation.redaction_approved', $approver, $request->id); // audit present: only the redaction is missing
        }, 'approved without redaction');
        $this->assertSame('pending', $request->fresh()->status);
    }

    // 5
    public function test_a_redaction_without_an_approved_request_is_refused(): void
    {
        $requester = $this->user('iaz_admin');
        $approver = $this->user('super_admin');
        $appeal = $this->decidedAppeal();
        $pending = $this->newRequest($requester, $appeal);

        $this->assertRefused(function () use ($appeal, $pending) {
            $this->markers(null, $pending->id);
            $this->redactDirectly($appeal, $pending->id);
        }, 'redaction with a pending request');

        $this->service()->reject($approver, $pending->id, 'Legal basis not established.');
        $this->assertRefused(function () use ($appeal, $pending) {
            $this->markers(null, $pending->id);
            $this->redactDirectly($appeal, $pending->id);
        }, 'redaction with a rejected request');

        $other = $this->decidedAppeal(null, 'Other Phrase');
        $approvedElsewhere = $this->newRequest($requester, $other);
        $this->service()->approve($approver, $approvedElsewhere->id, 'Legal basis verified for removal.');
        $this->assertRefused(function () use ($appeal, $approvedElsewhere) {
            $this->markers(null, $approvedElsewhere->id);
            $this->redactDirectly($appeal, $approvedElsewhere->id);
        }, "redaction with another appeal's approved request");

        $this->assertRefused(fn () => DB::table('moderation_appeals')->where('id', $appeal->id)->update(['wording' => null, 'term_key' => null, 'redacted_at' => now()]), 'redaction with no request');
        $this->assertRefused(fn () => DB::table('moderation_appeals')->where('id', $appeal->id)->update(['wording' => null]), 'wording cleared alone', ['42501', '23514']);

        // A correctly approved request, but the appeal update lacks the decision marker.
        $fresh = $this->decidedAppeal(null, 'Third Phrase');
        $c = $this->newRequest($requester, $fresh);
        $this->assertRefused(function () use ($fresh, $c, $approver) {
            $this->markers($approver, $c->id);
            $this->decideDirectly($c->id, $approver);
            $this->markers($approver, null);
            $this->redactDirectly($fresh, $c->id);
        }, 'redaction without the decision marker');

        $this->assertSame('Guarded Phrase', $appeal->fresh()->wording);
    }

    // 7
    public function test_a_bypass_that_omits_the_audit_entry_is_refused(): void
    {
        $requester = $this->user('iaz_admin');
        $approver = $this->user('super_admin');

        $appeal = $this->decidedAppeal();
        $request = $this->newRequest($requester, $appeal);
        $this->assertRefused(function () use ($appeal, $request, $approver) {
            $this->markers($approver, $request->id);
            $this->decideDirectly($request->id, $approver);
            $this->redactDirectly($appeal, $request->id); // fully valid, but no audit entry
        }, 'approval and redaction without the approval audit entry');
        foreach (['rejected', 'cancelled'] as $status) {
            $this->assertRefused(function () use ($request, $approver, $requester, $status) {
                if ($status === 'cancelled') {
                    $this->markers($requester, $request->id);
                    DB::table('moderation_redaction_requests')->where('id', $request->id)->update(['status' => 'cancelled', 'decided_at' => now()]);
                } else {
                    $this->markers($approver, $request->id);
                    $this->decideDirectly($request->id, $approver, 'rejected');
                }
            }, "{$status} without its audit entry");
        }

        $second = $this->decidedAppeal(null, 'Fourth Phrase');
        $this->assertRefused(function () use ($second, $requester) {
            $this->markers($requester);
            DB::table('moderation_redaction_requests')->insert([
                'id' => (string) Str::uuid(), 'appeal_id' => $second->id, 'requested_by' => $requester->id,
                'redaction_reason' => 'legal_requirement', 'request_rationale' => 'Inserted without audit.', 'requested_at' => now(), 'status' => 'pending',
            ]);
        }, 'request without its audit entry');

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(0, ModerationRedactionRequest::where('appeal_id', $second->id)->count());
    }

    // 8: the documented limit
    public function test_a_forged_audit_entry_passes_and_stays_in_the_append_only_log(): void
    {
        $appeal = $this->decidedAppeal();
        $approver = $this->user('super_admin');
        $request = $this->newRequest($this->user('iaz_admin'), $appeal);

        DB::transaction(function () use ($appeal, $request, $approver) {
            $this->markers($approver, $request->id);
            $this->decideDirectly($request->id, $approver);
            $this->redactDirectly($appeal, $request->id);
            $this->audit('moderation.redaction_approved', $approver, $request->id); // written by the bypass itself
            $this->force();
            $this->markers(null);
        });
        $this->assertNull($appeal->fresh()->wording, 'limit (D-081 item 9): existence is checked, not truthfulness');

        $entry = DB::table('audit_logs')->where('subject_id', $request->id)->where('action', 'moderation.redaction_approved')->first();
        $this->assertNotNull($entry);
        foreach ([
            fn () => DB::table('audit_logs')->where('id', $entry->id)->delete(),
            fn () => DB::table('audit_logs')->where('id', $entry->id)->update(['action' => 'x']),
        ] as $tamper) {
            try {
                DB::transaction($tamper);
                $this->fail('The audit entry could be changed');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }
    }

    // 9
    public function test_staff_account_deletion_keeps_requests_and_never_excuses_a_missing_audit_entry(): void
    {
        $requester = $this->user('iaz_admin');
        $approver = $this->user('super_admin');
        $appeal = $this->decidedAppeal();
        $request = $this->newRequest($requester, $appeal);
        $this->service()->approve($approver, $request->id, 'Legal basis verified for removal.');

        app(AccountDeletionService::class)->delete($requester->fresh());
        app(AccountDeletionService::class)->delete($approver->fresh());
        $this->force();
        $fresh = $request->fresh();
        $this->assertNull($fresh->requested_by);
        $this->assertNull($fresh->decided_by);
        $this->assertSame('approved', $fresh->status);
        $this->assertSame(2, DB::table('audit_logs')->where('subject_id', $request->id)->whereNotNull('actor_id')->count(), 'audit keeps the original actors');

        // A NULL actor never excuses a missing audit entry.
        $orphanRequester = $this->user('iaz_admin');
        $other = $this->decidedAppeal(null, 'Orphan Phrase');
        $this->assertRefused(function () use ($orphanRequester, $other) {
            $this->markers($orphanRequester);
            DB::table('moderation_redaction_requests')->insert([
                'id' => (string) Str::uuid(), 'appeal_id' => $other->id, 'requested_by' => $orphanRequester->id,
                'redaction_reason' => 'legal_requirement', 'request_rationale' => 'Inserted without audit.', 'requested_at' => now(), 'status' => 'pending',
            ]);
            $this->markers(null);
            app(AccountDeletionService::class)->delete($orphanRequester->fresh());
        }, 'missing audit entry hidden behind a deleted actor');

        // The account-deletion exception cannot be used while the account exists.
        $live = $this->newRequest($this->user('iaz_admin'), $this->decidedAppeal(null, 'Live Phrase'));
        $this->assertRefused(fn () => DB::table('moderation_redaction_requests')->where('id', $live->id)->update(['requested_by' => null]), 'NULLing a live requester');
    }

    // 10
    public function test_one_pending_and_one_approved_request_per_appeal(): void
    {
        $requester = $this->user('iaz_admin');
        $appeal = $this->decidedAppeal();
        $this->newRequest($requester, $appeal);
        $this->assertRefused(function () use ($requester, $appeal) {
            $this->markers($requester);
            DB::table('moderation_redaction_requests')->insert([
                'id' => (string) Str::uuid(), 'appeal_id' => $appeal->id, 'requested_by' => $requester->id,
                'redaction_reason' => 'legal_requirement', 'request_rationale' => 'A second pending request.', 'requested_at' => now(), 'status' => 'pending',
            ]);
        }, 'second pending request', ['23505']);

        $indexes = collect(DB::select("SELECT indexname, indexdef FROM pg_indexes WHERE tablename = 'moderation_redaction_requests'"))->pluck('indexdef', 'indexname');
        $this->assertStringContainsString("WHERE ((status)::text = 'approved'::text)", $indexes['moderation_redaction_one_approved'] ?? '');
        $this->assertStringContainsString('UNIQUE', $indexes['moderation_redaction_one_approved']);
        $this->assertStringContainsString("WHERE ((status)::text = 'pending'::text)", $indexes['moderation_redaction_one_pending'] ?? '');
    }

    // 11: races resolve to one outcome (single connection; see the P5 report)
    public function test_repeated_and_competing_decisions_resolve_to_one_outcome(): void
    {
        $requester = $this->user('iaz_admin');
        [$first, $second] = [$this->user('super_admin'), $this->user('super_admin')];
        $appeal = $this->decidedAppeal();
        $request = $this->newRequest($requester, $appeal);
        $this->service()->approve($first, $request->id, 'Legal basis verified for removal.');

        foreach ([
            fn () => $this->service()->approve($second, $request->id, 'A competing approval here.'),
            fn () => $this->service()->reject($second, $request->id, 'A competing rejection here.'),
            fn () => $this->service()->cancel($requester, $request->id),
            fn () => $this->newRequest($requester, $appeal),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('A competing action succeeded');
            } catch (ConflictHttpException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertRefused(function () use ($request, $second) {
            $this->markers($second, $request->id);
            $this->decideDirectly($request->id, $second, 'rejected');
        }, 'second decision directly in the database');
        $this->assertSame($first->id, $request->fresh()->decided_by);
    }

    private function deciderCheck(): string
    {
        return (string) DB::selectOne("SELECT pg_get_constraintdef(oid) AS d FROM pg_constraint WHERE conname = 'moderation_redaction_requests_check_3'")->d;
    }

    private function correctionMigration(): object
    {
        return require database_path('migrations/2026_11_29_400650_relax_redaction_decider_check.php');
    }

    public function test_the_decider_check_correction_refuses_to_roll_back_once_history_depends_on_it(): void
    {
        $approver = $this->user('super_admin');
        $request = $this->newRequest($this->user('iaz_admin'), $this->decidedAppeal());
        $this->service()->approve($approver, $request->id, 'Legal basis verified for removal.');
        app(AccountDeletionService::class)->delete($approver->fresh());
        $this->assertNull($request->fresh()->decided_by);
        $relaxed = $this->deciderCheck();

        try {
            $this->correctionMigration()->down();
            $this->fail('The correction was rolled back over historical data');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('forward-only', $e->getMessage());
            $this->assertStringContainsString('1 decided redaction request', $e->getMessage());
        }
        $this->assertSame($relaxed, $this->deciderCheck(), 'nothing was changed');
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame(2, DB::table('audit_logs')->where('subject_id', $request->id)->count(), 'audit history intact');
    }

    public function test_the_decider_check_correction_rolls_back_when_no_history_depends_on_it(): void
    {
        $migration = $this->correctionMigration();
        $this->assertStringNotContainsString('decided_by IS NOT NULL', $this->deciderCheck());
        $migration->down();
        $this->assertStringContainsString('decided_by IS NOT NULL', $this->deciderCheck(), "P1's original check restored");
        $migration->up();
        $this->assertStringNotContainsString('decided_by IS NOT NULL', $this->deciderCheck());
    }

    public function test_only_the_pending_index_violation_maps_to_409(): void
    {
        $requester = $this->user('iaz_admin');
        $appeal = $this->decidedAppeal();
        $this->newRequest($requester, $appeal);
        $capture = function (callable $write): QueryException {
            try {
                DB::transaction($write);
            } catch (QueryException $e) {
                return $e;
            }
            $this->fail('expected a database error');
        };

        $duplicate = $capture(function () use ($requester, $appeal) {
            $this->markers($requester);
            DB::table('moderation_redaction_requests')->insert([
                'id' => (string) Str::uuid(), 'appeal_id' => $appeal->id, 'requested_by' => $requester->id,
                'redaction_reason' => 'legal_requirement', 'request_rationale' => 'A competing request.', 'requested_at' => now(), 'status' => 'pending',
            ]);
        });
        $mapped = ModerationRedactions::conflictFor($duplicate);
        $this->assertInstanceOf(ConflictHttpException::class, $mapped);
        $this->assertSame(409, $mapped->getStatusCode());
        $this->assertSame($duplicate, $mapped->getPrevious());

        $unrelatedUnique = $capture(fn () => DB::table('content_restrictions')->insert([
            'id' => (string) Str::uuid(), 'kind' => 'skill', 'term_key' => 'guarded phrase', 'reason' => 'other', 'status' => 'active', 'restricted_at' => now(),
        ]));
        $this->assertSame('23505', $unrelatedUnique->getCode());
        $this->assertSame($unrelatedUnique, ModerationRedactions::conflictFor($unrelatedUnique), 'other uniqueness rules are not mapped');

        $refused = $capture(fn () => DB::table('moderation_redaction_requests')->delete());
        $this->assertSame($refused, ModerationRedactions::conflictFor($refused), 'other database errors are not mapped');
    }

    public function test_decided_requests_are_final_and_cannot_be_deleted_or_truncated(): void
    {
        $appeal = $this->decidedAppeal();
        $approver = $this->user('super_admin');
        $request = $this->newRequest($this->user('iaz_admin'), $appeal);
        $this->service()->reject($approver, $request->id, 'Legal basis not established.');

        $this->assertRefused(function () use ($request, $approver) {
            $this->markers($approver, $request->id);
            DB::table('moderation_redaction_requests')->where('id', $request->id)->update(['decision_rationale' => 'Rewritten afterwards.']);
        }, 'editing a decided request');
        $this->assertRefused(function () use ($request, $approver) {
            $this->markers($approver, $request->id);
            DB::table('moderation_redaction_requests')->where('id', $request->id)->update(['status' => 'pending', 'decided_by' => null, 'decided_at' => null, 'decision_rationale' => null]);
        }, 'reopening a decided request');
        $this->assertRefused(fn () => DB::table('moderation_redaction_requests')->where('id', $request->id)->delete(), 'deleting a request');
        $this->assertRefused(fn () => DB::statement('TRUNCATE moderation_redaction_requests CASCADE'), 'truncating requests');
        $this->assertSame('rejected', $request->fresh()->status);
    }

    public function test_decisions_need_the_markers_an_eligible_different_decider_and_not_the_appellant(): void
    {
        $requester = $this->user('super_admin');
        $approver = $this->user('super_admin');
        $superOwner = $this->user('super_admin', 'youth');
        $appeal = $this->decidedAppeal();
        $request = $this->newRequest($requester, $appeal);
        $decide = fn (User $actor, User $decider, ?string $decision) => function () use ($actor, $decider, $decision, $request) {
            $this->markers($actor, $decision);
            $this->decideDirectly($request->id, $decider);
        };

        $this->assertRefused(fn () => $this->decideDirectly($request->id, $approver), 'no markers');
        $other = $this->newRequest($requester, $this->decidedAppeal(null, 'Fifth Phrase'));
        $this->assertRefused($decide($approver, $approver, $other->id), 'marker for a different request');
        $this->assertRefused($decide($requester, $approver, $request->id), 'actor is not the decider');
        $this->assertRefused($decide($requester, $requester, $request->id), 'self-approval');
        $admin = $this->user('iaz_admin');
        $this->assertRefused($decide($admin, $admin, $request->id), 'decider without moderation.redaction.approve');
        $suspended = $this->user('super_admin');
        $suspended->forceFill(['status' => User::STATUS_SUSPENDED])->save();
        $this->assertRefused($decide($suspended, $suspended, $request->id), 'suspended decider');

        $theirs = $this->newRequest($requester, $this->decidedAppeal($superOwner, 'Sixth Phrase'));
        $this->assertRefused(function () use ($theirs, $superOwner) {
            $this->markers($superOwner, $theirs->id);
            $this->decideDirectly($theirs->id, $superOwner);
        }, 'decider is the appellant');

        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_requests_need_an_eligible_requester_and_a_decided_unredacted_appeal_not_their_own(): void
    {
        $requester = $this->user('iaz_admin');
        $insert = fn (?User $actor, ModerationAppeal $appeal, User $by, array $extra = []) => function () use ($actor, $appeal, $by, $extra) {
            $this->markers($actor);
            DB::table('moderation_redaction_requests')->insert(array_merge([
                'id' => (string) Str::uuid(), 'appeal_id' => $appeal->id, 'requested_by' => $by->id,
                'redaction_reason' => 'legal_requirement', 'request_rationale' => 'Direct insert for the test.', 'requested_at' => now(), 'status' => 'pending',
            ], $extra));
        };
        $decided = $this->decidedAppeal();
        $pending = $this->appeal($this->customSkill($this->youth(), 'Pending Phrase'), $this->restriction('Pending Phrase'));
        $moderatorOwner = $this->user('iaz_admin', 'youth');
        $own = $this->decidedAppeal($moderatorOwner, 'Own Phrase');
        $youth = $this->youth();

        $this->assertRefused($insert(null, $decided, $requester), 'no actor marker');
        $this->assertRefused($insert($this->user('iaz_admin'), $decided, $requester), 'actor marker for someone else');
        $this->assertRefused($insert($requester, $pending, $requester), 'pending appeal (Q1)');
        $this->assertRefused($insert($moderatorOwner, $own, $moderatorOwner), 'own appeal (Q2)');
        $this->assertRefused($insert($youth, $decided, $youth), 'requester without content.moderate');
        $this->assertRefused($insert($requester, $decided, $requester, ['status' => 'approved', 'decided_by' => $this->user('super_admin')->id, 'decided_at' => now()]), 'starting approved');
        $this->assertSame(0, ModerationRedactionRequest::count());
    }

    public function test_redaction_is_permanent_and_new_appeals_cannot_start_redacted(): void
    {
        $appeal = $this->decidedAppeal();
        $request = $this->newRequest($this->user('iaz_admin'), $appeal);
        $this->service()->approve($this->user('super_admin'), $request->id, 'Legal basis verified for removal.');

        $this->assertRefused(fn () => DB::table('moderation_appeals')->where('id', $appeal->id)->update(['wording' => 'Guarded Phrase', 'term_key' => 'guarded phrase']), 'restoring the wording');
        $this->assertRefused(fn () => DB::table('moderation_appeals')->where('id', $appeal->id)->update(['redacted_at' => null, 'redaction_request_id' => null, 'wording' => 'x', 'term_key' => 'x']), 'un-redacting');
        $this->assertRefused(fn () => DB::table('moderation_appeals')->insert([
            'id' => (string) Str::uuid(), 'case_reference' => 'MOD-RDCT01', 'entry_type' => 'skill', 'restriction_id' => $appeal->restriction_id,
            'status' => 'upheld', 'redacted_at' => now(), 'redaction_request_id' => $request->id,
        ]), 'new appeal starting redacted');

        // Ordinary appeal updates still work (e.g. P4b anonymisation).
        DB::table('moderation_appeals')->where('id', $appeal->id)->update(['message' => null, 'anonymised_at' => now()]);
        $this->assertNotNull($appeal->fresh()->anonymised_at);
    }
}
