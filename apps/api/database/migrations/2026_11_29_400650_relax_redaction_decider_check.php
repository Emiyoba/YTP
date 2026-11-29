<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M2 checkpoint 4.3: corrects P1's redaction-decider CHECK (D-081 item 10).
 *
 * P1's moderation_redaction_requests_check_3 required `decided_by` on every
 * approved or rejected request. But `decided_by` is set to NULL by its
 * foreign key when the decider's account is deleted through the account
 * deletion service (P4b), so deleting such an account would be impossible.
 * The corrected CHECK requires only the decision time. The decider is still
 * required AT DECISION TIME by the P5 row guard, and its audit entry (which
 * keeps the original actor) by the P5 commit-time check.
 *
 * Separate from the P5 migration so that rolling back P5 never has to
 * restore the old CHECK. FORWARD-ONLY once real data depends on it: down()
 * refuses, and changes nothing, while any decided request has lost its
 * decider, because restoring the old CHECK would require rewriting history.
 */
return new class extends Migration
{
    private const CONSTRAINT = 'moderation_redaction_requests_check_3';

    public function up(): void
    {
        DB::unprepared(sprintf(<<<'SQL'
            ALTER TABLE moderation_redaction_requests DROP CONSTRAINT %1$s;
            ALTER TABLE moderation_redaction_requests ADD CONSTRAINT %1$s
                CHECK (status NOT IN ('approved', 'rejected') OR decided_at IS NOT NULL);
        SQL, self::CONSTRAINT));
    }

    public function down(): void
    {
        $orphaned = (int) DB::table('moderation_redaction_requests')
            ->whereIn('status', ['approved', 'rejected'])->whereNull('decided_by')->count();
        if ($orphaned > 0) {
            throw new RuntimeException(sprintf(
                'Cannot restore P1\'s redaction-decider check: %d decided redaction request(s) belong to staff accounts '
                .'deleted through the account deletion service (P4b), so their decider is now NULL. Restoring the old '
                .'check would require rewriting history. This correction is forward-only (D-081 item 10); nothing was changed.',
                $orphaned,
            ));
        }

        DB::unprepared(sprintf(<<<'SQL'
            ALTER TABLE moderation_redaction_requests DROP CONSTRAINT %1$s;
            ALTER TABLE moderation_redaction_requests ADD CONSTRAINT %1$s
                CHECK (status NOT IN ('approved', 'rejected') OR (decided_by IS NOT NULL AND decided_at IS NOT NULL));
        SQL, self::CONSTRAINT));
    }
};
