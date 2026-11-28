<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 checkpoint 4.3, P1: custom-entry moderation tables (M2_PLAN §1c, D-075 to
 * D-078). Additive only: creates new tables and touches no existing table.
 *
 * - content_restrictions holds no user identifiers.
 * - Exceptions store an HMAC of the exact wording (dedicated, versioned keys),
 *   never the text.
 * - Redaction requests never contain the wording; the decider can never be
 *   the requester (CHECK).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_restrictions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 10);
            $table->string('term_key', 80);
            $table->string('reason', 20);
            $table->string('internal_note', 500)->nullable();
            $table->string('status', 10)->default('active');
            $table->foreignUuid('restricted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('restricted_at');
            $table->foreignUuid('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('lifted_at')->nullable();
            $table->string('lift_internal_note', 500)->nullable();
            $table->timestamps();
            $table->index(['kind', 'term_key']);
        });

        Schema::create('content_restriction_reason_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('restriction_id')->constrained('content_restrictions')->restrictOnDelete();
            $table->string('previous_reason', 20);
            $table->string('new_reason', 20);
            $table->string('rationale', 500);
            $table->foreignUuid('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at');
        });

        Schema::create('moderation_appeals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('case_reference', 16)->unique();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entry_type', 10);
            $table->uuid('entry_id')->nullable();
            $table->foreignUuid('restriction_id')->constrained('content_restrictions')->restrictOnDelete();
            $table->string('wording', 80)->nullable();
            $table->string('term_key', 80)->nullable();
            $table->string('message', 500)->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note_for_owner', 500)->nullable();
            $table->string('internal_note', 500)->nullable();
            $table->timestamp('anonymised_at')->nullable();
            $table->timestamp('redacted_at')->nullable();
            $table->uuid('redaction_request_id')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index('status');
        });

        Schema::create('moderation_exceptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('appeal_id')->constrained('moderation_appeals')->restrictOnDelete();
            $table->foreignUuid('restriction_id')->constrained('content_restrictions')->restrictOnDelete();
            $table->string('entry_type', 10);
            $table->uuid('entry_id')->nullable();
            $table->char('wording_hmac', 64);
            $table->string('hmac_key_version', 20);
            $table->string('rationale', 500);
            $table->foreignUuid('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('granted_at');
            $table->string('status', 10)->default('active');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 20)->nullable();
            $table->timestamps();
            $table->index(['entry_type', 'entry_id', 'status']);
        });

        Schema::create('moderation_redaction_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('appeal_id')->constrained('moderation_appeals')->restrictOnDelete();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('redaction_reason', 30);
            $table->string('request_rationale', 500);
            $table->timestamp('requested_at');
            $table->string('status', 10)->default('pending');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_rationale', 500)->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::table('moderation_appeals', function (Blueprint $table) {
            $table->foreign('redaction_request_id')->references('id')->on('moderation_redaction_requests')->restrictOnDelete();
        });

        Schema::create('moderation_identity_access', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('appeal_id')->constrained('moderation_appeals')->restrictOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500);
            $table->timestamp('created_at');
            $table->string('notice_status', 20);
            $table->string('delay_basis', 10)->nullable();
            $table->string('delay_reason', 500)->nullable();
            $table->timestamp('delay_review_due_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->foreignUuid('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('release_type', 10)->nullable();
            $table->string('not_deliverable_reason', 20)->nullable();
            $table->timestamp('not_deliverable_at')->nullable();
            $table->index(['notice_status', 'delay_review_due_at']);
        });

        Schema::create('moderation_notice_delay_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('identity_access_id')->constrained('moderation_identity_access')->restrictOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('basis', 10);
            $table->string('justification', 500);
            $table->timestamp('reviewed_at');
            $table->timestamp('next_review_due_at');
        });

        $reasons = "('abusive', 'discriminatory', 'sexually_explicit', 'threatening', 'other')";
        foreach ([
            'content_restrictions' => [
                "kind IN ('skill', 'language')",
                "reason IN {$reasons}",
                "status IN ('active', 'lifted')",
                'char_length(term_key) >= 1 AND term_key = lower(term_key)',
                "(status = 'lifted') = (lifted_at IS NOT NULL)",
            ],
            'content_restriction_reason_changes' => [
                "previous_reason IN {$reasons} AND new_reason IN {$reasons} AND previous_reason <> new_reason",
                'char_length(rationale) >= 1',
            ],
            'moderation_appeals' => [
                "entry_type IN ('skill', 'language')",
                "status IN ('pending', 'upheld', 'exception_granted', 'withdrawn', 'superseded')",
                // The wording snapshot may be missing only after an approved redaction.
                '(wording IS NOT NULL AND term_key IS NOT NULL) OR redacted_at IS NOT NULL',
                '(redacted_at IS NULL) = (redaction_request_id IS NULL)',
                "status NOT IN ('upheld', 'exception_granted') OR decided_at IS NOT NULL",
            ],
            'moderation_exceptions' => [
                "entry_type IN ('skill', 'language')",
                "wording_hmac ~ '^[0-9a-f]{64}$'",
                "status IN ('active', 'ended')",
                "(status = 'ended') = (ended_at IS NOT NULL AND end_reason IS NOT NULL)",
                "end_reason IS NULL OR end_reason IN ('wording_changed', 'entry_deleted', 'restriction_lifted', 'account_deleted')",
            ],
            'moderation_redaction_requests' => [
                "redaction_reason IN ('legal_requirement', 'operational_requirement', 'data_subject_request')",
                "status IN ('pending', 'approved', 'rejected', 'cancelled')",
                // Two-person control: nobody decides their own request (D-075, D-077).
                'decided_by IS NULL OR requested_by IS NULL OR decided_by <> requested_by',
                "status NOT IN ('approved', 'rejected') OR (decided_by IS NOT NULL AND decided_at IS NOT NULL)",
            ],
            'moderation_identity_access' => [
                'char_length(reason) >= 10',
                "notice_status IN ('sent', 'delayed', 'not_deliverable')",
                "delay_basis IS NULL OR delay_basis IN ('legal', 'safety')",
                "notice_status <> 'delayed' OR (delay_basis IS NOT NULL AND delay_reason IS NOT NULL AND delay_review_due_at IS NOT NULL)",
                "release_type IS NULL OR release_type IN ('moderator', 'automatic')",
                "notice_status <> 'not_deliverable' OR (not_deliverable_reason = 'account_deleted' AND not_deliverable_at IS NOT NULL)",
            ],
            'moderation_notice_delay_reviews' => [
                "basis IN ('legal', 'safety')",
                'char_length(justification) >= 1',
                'next_review_due_at > reviewed_at',
            ],
        ] as $table => $checks) {
            foreach ($checks as $i => $check) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_check_{$i} CHECK ({$check})");
            }
        }

        DB::statement("CREATE UNIQUE INDEX content_restrictions_one_active ON content_restrictions (kind, term_key) WHERE status = 'active'");
        DB::statement("CREATE UNIQUE INDEX moderation_appeals_one_pending ON moderation_appeals (entry_type, entry_id) WHERE status = 'pending' AND entry_id IS NOT NULL");
        DB::statement("CREATE UNIQUE INDEX moderation_exceptions_one_active ON moderation_exceptions (entry_type, entry_id) WHERE status = 'active' AND entry_id IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_notice_delay_reviews');
        Schema::dropIfExists('moderation_identity_access');
        Schema::table('moderation_appeals', fn (Blueprint $table) => $table->dropForeign(['redaction_request_id']));
        Schema::dropIfExists('moderation_redaction_requests');
        Schema::dropIfExists('moderation_exceptions');
        Schema::dropIfExists('moderation_appeals');
        Schema::dropIfExists('content_restriction_reason_changes');
        Schema::dropIfExists('content_restrictions');
    }
};
