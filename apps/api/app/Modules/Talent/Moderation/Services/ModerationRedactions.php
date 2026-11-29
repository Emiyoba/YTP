<?php

namespace App\Modules\Talent\Moderation\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use App\Modules\Talent\Moderation\Models\ModerationRedactionRequest;
use App\Modules\Talent\Moderation\Support\RationaleScreen;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Two-person redaction of an appeal's wording snapshot (M2_PLAN §1c rule 12;
 * D-075 item 7, D-077 item 4, D-081).
 *
 * - A content.moderate holder REQUESTS; a DIFFERENT active super_admin with
 *   moderation.redaction.approve APPROVES or REJECTS; only the requester
 *   CANCELS, while pending. Nobody acts on an appeal they submitted.
 * - Only decided or closed appeals; one pending request per appeal.
 * - Approval clears ONLY `wording` and `term_key`; nothing else changes.
 * - The wording is never written to a request or an audit entry, and
 *   rationales that repeat it are refused (RationaleScreen, with its limits).
 * - Every write runs with the transaction-local markers the database guards
 *   require, writes its audit entry, and then FORCES the commit-time checks
 *   (SET CONSTRAINTS … IMMEDIATE), so they hold at the end of every operation
 *   even inside a larger transaction. Lock order: appeal, then request.
 */
class ModerationRedactions
{
    public const REASONS = ['legal_requirement', 'operational_requirement', 'data_subject_request'];

    private const CHECKS = 'moderation_redaction_requests_consistency, moderation_appeals_redaction_consistency';

    public function __construct(private readonly AuditLogger $audit) {}

    /** The one uniqueness rule a competing or duplicate request can meet (D-081 item 3). */
    public const PENDING_INDEX = 'moderation_redaction_one_pending';

    /**
     * Maps ONLY a violation of the one-pending-request index to 409. Every
     * other database error is returned unchanged (and stays a server error).
     */
    public static function conflictFor(\Throwable $e): \Throwable
    {
        if ($e instanceof UniqueConstraintViolationException && str_contains($e->getMessage(), '"'.self::PENDING_INDEX.'"')) {
            return new ConflictHttpException('A redaction request is already pending for this review.', $e);
        }

        return $e;
    }

    public function request(User $actor, string $appealId, string $reason, string $rationale): ModerationRedactionRequest
    {
        try {
            return $this->createRequest($actor, $appealId, $reason, $rationale);
        } catch (UniqueConstraintViolationException $e) {
            throw self::conflictFor($e);
        }
    }

    /** Protected only so a test can simulate a lost race; request() is the entry point. */
    protected function createRequest(User $actor, string $appealId, string $reason, string $rationale): ModerationRedactionRequest
    {
        return DB::transaction(function () use ($actor, $appealId, $reason, $rationale) {
            $appeal = ModerationAppeal::whereKey($appealId)->lockForUpdate()->firstOrFail();
            if ($appeal->user_id !== null && $appeal->user_id === $actor->id) {
                throw new AccessDeniedHttpException('You cannot request redaction of a review you submitted.');
            }
            if ($appeal->status === 'pending') {
                throw new ConflictHttpException('Decide the review before requesting redaction.');
            }
            if ($appeal->redacted_at !== null) {
                throw new ConflictHttpException('The wording has already been redacted from this review.');
            }
            if (ModerationRedactionRequest::where('appeal_id', $appeal->id)->where('status', 'pending')->exists()) {
                throw new ConflictHttpException('A redaction request is already pending for this review.');
            }
            $this->screen($rationale, $appeal->wording, 'request_rationale');

            return $this->withMarkers($actor, null, function () use ($actor, $appeal, $reason, $rationale) {
                $request = ModerationRedactionRequest::create([
                    'appeal_id' => $appeal->id, 'requested_by' => $actor->id, 'redaction_reason' => $reason,
                    'request_rationale' => $rationale, 'requested_at' => now(), 'status' => 'pending',
                ]);
                $this->audit->record('moderation.redaction_requested', $actor, $request, metadata: [
                    'redaction_request_id' => $request->id, 'appeal_id' => $appeal->id, 'reason' => $reason,
                ]);

                return $request;
            });
        });
    }

    public function approve(User $actor, string $requestId, string $rationale): ModerationRedactionRequest
    {
        return $this->decide($actor, $requestId, $rationale, true);
    }

    public function reject(User $actor, string $requestId, string $rationale): ModerationRedactionRequest
    {
        return $this->decide($actor, $requestId, $rationale, false);
    }

    public function cancel(User $actor, string $requestId): ModerationRedactionRequest
    {
        return DB::transaction(function () use ($actor, $requestId) {
            [$appeal, $request] = $this->lock($requestId);
            if ($request->requested_by === null || $request->requested_by !== $actor->id) {
                throw new AccessDeniedHttpException('Only the person who requested it can cancel this redaction request.');
            }
            if ($request->status !== 'pending') {
                throw new ConflictHttpException('This redaction request has already been decided.');
            }

            return $this->withMarkers($actor, $request->id, function () use ($actor, $appeal, $request) {
                $request->update(['status' => 'cancelled', 'decided_at' => now()]);
                $this->audit->record('moderation.redaction_cancelled', $actor, $request, metadata: [
                    'redaction_request_id' => $request->id, 'appeal_id' => $appeal->id,
                ]);

                return $request;
            });
        });
    }

    /** True when at least one active approver exists who is neither the requester nor the appellant. */
    public function approvalAvailable(ModerationRedactionRequest $request, ?string $appellantId): bool
    {
        return User::query()
            ->where('status', User::STATUS_ACTIVE)
            ->whereNotIn('id', array_values(array_filter([$request->requested_by, $appellantId])))
            ->whereHas('roles.permissions', fn ($q) => $q->where('slug', 'moderation.redaction.approve'))
            ->exists();
    }

    private function decide(User $actor, string $requestId, string $rationale, bool $approve): ModerationRedactionRequest
    {
        return DB::transaction(function () use ($actor, $requestId, $rationale, $approve) {
            [$appeal, $request] = $this->lock($requestId);
            if (! $actor->hasPermission('moderation.redaction.approve')) {
                throw new AccessDeniedHttpException('Only an authorised super administrator can decide redaction requests.');
            }
            if ($request->requested_by !== null && $request->requested_by === $actor->id) {
                throw new AccessDeniedHttpException('You cannot decide a redaction request you made.');
            }
            if ($appeal->user_id !== null && $appeal->user_id === $actor->id) {
                throw new AccessDeniedHttpException('You cannot decide a redaction of a review you submitted.');
            }
            if ($request->status !== 'pending') {
                throw new ConflictHttpException('This redaction request has already been decided.');
            }
            if ($appeal->redacted_at !== null) {
                throw new ConflictHttpException('The wording has already been redacted from this review.');
            }
            $this->screen($rationale, $appeal->wording, 'rationale');

            return $this->withMarkers($actor, $request->id, function () use ($actor, $appeal, $request, $rationale, $approve) {
                $now = now();
                $request->update([
                    'status' => $approve ? 'approved' : 'rejected', 'decided_by' => $actor->id,
                    'decided_at' => $now, 'decision_rationale' => $rationale,
                ]);
                if ($approve) {
                    $appeal->update(['wording' => null, 'term_key' => null, 'redacted_at' => $now, 'redaction_request_id' => $request->id]);
                }
                $this->audit->record($approve ? 'moderation.redaction_approved' : 'moderation.redaction_rejected', $actor, $request, metadata: [
                    'redaction_request_id' => $request->id, 'appeal_id' => $appeal->id, 'reason' => $request->redaction_reason,
                ]);

                return $request;
            });
        });
    }

    /** @return array{0: ModerationAppeal, 1: ModerationRedactionRequest} Lock order: appeal, then request. */
    private function lock(string $requestId): array
    {
        $appealId = ModerationRedactionRequest::whereKey($requestId)->value('appeal_id') ?? abort(404);
        $appeal = ModerationAppeal::whereKey($appealId)->lockForUpdate()->firstOrFail();
        $request = ModerationRedactionRequest::whereKey($requestId)->lockForUpdate()->firstOrFail();

        return [$appeal, $request];
    }

    private function screen(string $rationale, ?string $wording, string $field): void
    {
        if (RationaleScreen::repeats($rationale, $wording)) {
            $message = 'The rationale must not repeat the wording under review. Describe it instead.';
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /**
     * Runs the writes with the markers the database guards require, then
     * forces the commit-time consistency and audit checks before returning.
     * On failure the transaction (or savepoint) rolls back, which also undoes
     * the transaction-local markers.
     */
    private function withMarkers(User $actor, ?string $decision, Closure $writes): mixed
    {
        DB::selectOne("SELECT set_config('ytp.redaction_actor', ?, true)", [(string) $actor->id]);
        DB::selectOne("SELECT set_config('ytp.redaction_decision', ?, true)", [(string) $decision]);
        $result = $writes();
        DB::statement('SET CONSTRAINTS '.self::CHECKS.' IMMEDIATE');
        DB::statement('SET CONSTRAINTS '.self::CHECKS.' DEFERRED');
        DB::selectOne("SELECT set_config('ytp.redaction_actor', '', true)");
        DB::selectOne("SELECT set_config('ytp.redaction_decision', '', true)");

        return $result;
    }
}
