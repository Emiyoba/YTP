<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M4.5 (D-115 F7, F14; M4_PLAN §M4.5): finance administration.
 *  - credit_requests: awards (free credits, F14) and manual adjustments, requested by one person and
 *    approved by another (two-person control, F7). Approval writes the ledger journal;
 *  - reconciliation_runs and reconciliation_findings: what each check found. A finding stays open
 *    while it is still found and is cleared when it no longer is; staff may resolve one with a note.
 *    Repairs are never edits: they go through a refund or a two-person adjustment.
 * The Finance Officer role and permissions are in config/rbac.php (synced by RbacSeeder).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 12);
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('credits');
            $table->string('note', 500);
            $table->string('related_reference', 60)->nullable();
            $table->string('status', 10);
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignUuid('journal_id')->nullable()->unique()->constrained('credit_journals')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
            $table->index('user_id');
        });

        Schema::create('reconciliation_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('trigger', 10);
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->integer('open_findings')->default(0);
            $table->integer('new_findings')->default(0);
            $table->integer('cleared_findings')->default(0);
            $table->index('started_at');
        });

        Schema::create('reconciliation_findings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('check', 40);
            $table->string('subject_type', 30);
            $table->string('subject_id', 60);
            $table->string('subject_reference', 60)->nullable();
            $table->jsonb('details')->default('{}');
            $table->string('status', 10);
            $table->foreignUuid('first_run_id')->constrained('reconciliation_runs')->restrictOnDelete();
            $table->foreignUuid('last_run_id')->constrained('reconciliation_runs')->restrictOnDelete();
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->timestampTz('closed_at')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution_note', 500)->nullable();
            $table->index(['status', 'check']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE credit_requests
                ADD CONSTRAINT credit_requests_kind_check CHECK (kind IN ('award', 'adjustment')),
                ADD CONSTRAINT credit_requests_credits_check CHECK (credits <> 0 AND (kind = 'adjustment' OR credits > 0) AND abs(credits) <= 100000),
                ADD CONSTRAINT credit_requests_note_check CHECK (char_length(btrim(note)) >= 10),
                ADD CONSTRAINT credit_requests_status_check CHECK (status IN ('requested', 'approved', 'rejected', 'cancelled')),
                -- Two people; cancelling is the one decision the requester makes.
                ADD CONSTRAINT credit_requests_two_people_check CHECK (status = 'cancelled' OR decided_by IS NULL OR requested_by IS NULL OR decided_by <> requested_by),
                ADD CONSTRAINT credit_requests_decided_check CHECK ((status = 'requested') = (decided_at IS NULL)),
                ADD CONSTRAINT credit_requests_journal_check CHECK ((status = 'approved') = (journal_id IS NOT NULL));
            ALTER TABLE reconciliation_runs
                ADD CONSTRAINT reconciliation_runs_trigger_check CHECK (trigger IN ('schedule', 'manual'));
            ALTER TABLE reconciliation_findings
                ADD CONSTRAINT reconciliation_findings_status_check CHECK (status IN ('open', 'cleared', 'resolved')),
                ADD CONSTRAINT reconciliation_findings_closed_check CHECK ((status = 'open') = (closed_at IS NULL)),
                ADD CONSTRAINT reconciliation_findings_resolved_check CHECK (status <> 'resolved' OR char_length(btrim(coalesce(resolution_note, ''))) >= 10),
                ADD CONSTRAINT reconciliation_findings_details_check CHECK (jsonb_typeof(details) = 'object');
            CREATE UNIQUE INDEX reconciliation_findings_open_unique ON reconciliation_findings ("check", subject_type, subject_id) WHERE status = 'open';

            -- A request moves once, from requested to a decision; what was asked never changes; never deleted.
            CREATE OR REPLACE FUNCTION credit_requests_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Credit requests are never deleted.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'requested' OR NEW.user_id IS NULL OR NEW.requested_by IS NULL THEN
                        RAISE EXCEPTION 'A credit request starts requested, for a person, by a person.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                -- Allowed: clearing a deleted account from the record.
                IF (to_jsonb(NEW) - 'user_id' - 'requested_by' - 'decided_by') = (to_jsonb(OLD) - 'user_id' - 'requested_by' - 'decided_by')
                   AND (NEW.user_id IS NULL OR NEW.user_id = OLD.user_id)
                   AND (NEW.requested_by IS NULL OR NEW.requested_by = OLD.requested_by)
                   AND (NEW.decided_by IS NULL OR NEW.decided_by = OLD.decided_by) THEN
                    RETURN NEW;
                END IF;
                IF OLD.status <> 'requested' OR NEW.status = 'requested'
                   OR NEW.kind <> OLD.kind OR NEW.credits <> OLD.credits OR NEW.note <> OLD.note
                   OR NEW.related_reference IS DISTINCT FROM OLD.related_reference
                   OR NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.requested_by IS DISTINCT FROM OLD.requested_by
                   OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A credit request is decided once and never changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.status = 'cancelled' AND NEW.decided_by IS DISTINCT FROM OLD.requested_by THEN
                    RAISE EXCEPTION 'Only the requester cancels a request.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER credit_requests_guard BEFORE INSERT OR UPDATE OR DELETE ON credit_requests
                FOR EACH ROW EXECUTE FUNCTION credit_requests_guard();


            -- Findings: what was found never changes; an open finding is closed once (cleared or resolved).
            CREATE OR REPLACE FUNCTION reconciliation_findings_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Findings are never deleted.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.resolved_by IS NULL AND OLD.resolved_by IS NOT NULL
                   AND (to_jsonb(NEW) - 'resolved_by') = (to_jsonb(OLD) - 'resolved_by') THEN
                    RETURN NEW;
                END IF;
                IF NEW."check" <> OLD."check" OR NEW.subject_type <> OLD.subject_type OR NEW.subject_id <> OLD.subject_id
                   OR NEW.first_run_id <> OLD.first_run_id OR NEW.first_seen_at <> OLD.first_seen_at
                   OR OLD.status <> 'open' THEN
                    RAISE EXCEPTION 'A closed finding cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER reconciliation_findings_guard BEFORE UPDATE OR DELETE ON reconciliation_findings
                FOR EACH ROW EXECUTE FUNCTION reconciliation_findings_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_findings');
        Schema::dropIfExists('reconciliation_runs');
        Schema::dropIfExists('credit_requests');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS credit_requests_guard();
            DROP FUNCTION IF EXISTS reconciliation_findings_guard();
        SQL);
    }
};
