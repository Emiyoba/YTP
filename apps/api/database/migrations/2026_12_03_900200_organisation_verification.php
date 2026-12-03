<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3.2 (D-102, M3_PLAN §M3.2): organisation verification.
 *  - organisations gain a verification status (unverified, pending, verified, changes_requested,
 *    rejected, expired, suspended) with allowed transitions enforced by a trigger;
 *  - evidence files (a new document purpose, `organisation_evidence`: PDF, JPG or PNG) uploaded by
 *    owners, by kind;
 *  - verification requests (one open per organisation) with the representative, the declaration
 *    and a snapshot of the evidence submitted;
 *  - an append-only history of every status change (who, when, reason).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->string('verification_status', 20)->default('unverified');
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('verification_expires_at')->nullable();
            $table->index('verification_status');
        });

        Schema::create('organisation_evidence', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            // Cascade: an upload whose storage write fails removes its reservation, and this row with it.
            $table->foreignUuid('document_id')->unique()->constrained('documents')->cascadeOnDelete();
            $table->string('kind', 40);
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index('organisation_id');
        });

        Schema::create('organisation_verification_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('representative_name', 150);
            $table->string('representative_position', 100);
            $table->string('declaration_version', 10);
            $table->jsonb('evidence');
            $table->string('status', 20)->default('pending');
            $table->foreignUuid('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_reason')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();

            $table->index(['organisation_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('organisation_verification_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('request_id')->nullable()->constrained('organisation_verification_requests')->cascadeOnDelete();
            $table->string('from_status', 20);
            $table->string('to_status', 20);
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['organisation_id', 'created_at']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE organisations
                ADD CONSTRAINT organisations_verification_status_check CHECK (verification_status IN
                    ('unverified', 'pending', 'verified', 'changes_requested', 'rejected', 'expired', 'suspended')),
                ADD CONSTRAINT organisations_verified_dates_check CHECK (verification_status <> 'verified'
                    OR (verified_at IS NOT NULL AND verification_expires_at IS NOT NULL AND verification_expires_at > verified_at));

            ALTER TABLE organisation_evidence
                ADD CONSTRAINT organisation_evidence_kind_check CHECK (kind IN ('pacra_certificate', 'zra_tpin', 'ngo_registration',
                    'official_letter', 'education_registration', 'trading_licence_or_tpin', 'reference', 'other'));

            ALTER TABLE organisation_verification_requests
                ADD CONSTRAINT organisation_verification_requests_status_check CHECK (status IN
                    ('pending', 'verified', 'changes_requested', 'rejected', 'withdrawn')),
                ADD CONSTRAINT organisation_verification_requests_decided_check CHECK ((status = 'pending') = (decided_at IS NULL)),
                ADD CONSTRAINT organisation_verification_requests_reason_check CHECK (status NOT IN ('changes_requested', 'rejected')
                    OR (decision_reason IS NOT NULL AND char_length(btrim(decision_reason)) >= 3)),
                ADD CONSTRAINT organisation_verification_requests_representative_check CHECK (
                    char_length(btrim(representative_name)) >= 2 AND char_length(btrim(representative_position)) >= 2),
                ADD CONSTRAINT organisation_verification_requests_evidence_check CHECK (jsonb_typeof(evidence) = 'array');

            -- One open request per organisation.
            CREATE UNIQUE INDEX organisation_verification_requests_open_unique ON organisation_verification_requests (organisation_id)
                WHERE status = 'pending';

            -- A request is decided once: pending -> one outcome, never changed afterwards.
            CREATE OR REPLACE FUNCTION organisation_verification_requests_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.organisation_id <> OLD.organisation_id OR NEW.created_at <> OLD.created_at
                   OR NEW.representative_name <> OLD.representative_name OR NEW.representative_position <> OLD.representative_position
                   OR NEW.declaration_version <> OLD.declaration_version OR NEW.evidence <> OLD.evidence THEN
                    RAISE EXCEPTION 'A submitted verification request cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF OLD.status <> 'pending' AND (NEW.status <> OLD.status OR NEW.decided_at IS DISTINCT FROM OLD.decided_at
                   OR NEW.decision_reason IS DISTINCT FROM OLD.decision_reason
                   OR (NEW.reviewer_id IS DISTINCT FROM OLD.reviewer_id AND NEW.reviewer_id IS NOT NULL)) THEN
                    RAISE EXCEPTION 'A decided verification request cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER organisation_verification_requests_guard BEFORE UPDATE ON organisation_verification_requests
                FOR EACH ROW EXECUTE FUNCTION organisation_verification_requests_guard();

            -- Allowed status changes. Suspension (verified <-> suspended) arrives with moderation (M3.6).
            CREATE OR REPLACE FUNCTION organisations_verification_transition_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.verification_status = OLD.verification_status THEN
                    RETURN NEW;
                END IF;
                IF NOT (
                    (OLD.verification_status IN ('unverified', 'changes_requested', 'rejected', 'expired') AND NEW.verification_status = 'pending')
                    OR (OLD.verification_status = 'pending' AND NEW.verification_status IN ('verified', 'changes_requested', 'rejected', 'unverified'))
                    OR (OLD.verification_status = 'verified' AND NEW.verification_status = 'expired')
                ) THEN
                    RAISE EXCEPTION 'Verification status cannot move from % to %.', OLD.verification_status, NEW.verification_status
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER organisations_verification_transition_guard BEFORE UPDATE OF verification_status ON organisations
                FOR EACH ROW EXECUTE FUNCTION organisations_verification_transition_guard();

            -- New organisations start unverified.
            CREATE OR REPLACE FUNCTION organisations_verification_insert_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.verification_status <> 'unverified' OR NEW.verified_at IS NOT NULL OR NEW.verification_expires_at IS NOT NULL THEN
                    RAISE EXCEPTION 'A new organisation starts unverified.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER organisations_verification_insert_guard BEFORE INSERT ON organisations
                FOR EACH ROW EXECUTE FUNCTION organisations_verification_insert_guard();

            -- Evidence rows point only at organisation evidence documents.
            CREATE OR REPLACE FUNCTION organisation_evidence_guard() RETURNS trigger AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM documents WHERE id = NEW.document_id AND purpose = 'organisation_evidence') THEN
                    RAISE EXCEPTION 'Only organisation evidence documents can be attached.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'UPDATE' AND (NEW.organisation_id <> OLD.organisation_id OR NEW.document_id <> OLD.document_id OR NEW.kind <> OLD.kind) THEN
                    RAISE EXCEPTION 'Evidence cannot be moved or relabelled.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER organisation_evidence_guard BEFORE INSERT OR UPDATE ON organisation_evidence
                FOR EACH ROW EXECUTE FUNCTION organisation_evidence_guard();

            -- The history is append-only. The only update allowed is clearing a deleted account
            -- (foreign key SET NULL); rows go only when their organisation is deleted.
            CREATE OR REPLACE FUNCTION organisation_verification_events_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.actor_id IS NULL AND (NEW.id, NEW.organisation_id, NEW.request_id, NEW.from_status, NEW.to_status, NEW.reason, NEW.created_at)
                       IS NOT DISTINCT FROM (OLD.id, OLD.organisation_id, OLD.request_id, OLD.from_status, OLD.to_status, OLD.reason, OLD.created_at) THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'Verification history cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF EXISTS (SELECT 1 FROM organisations WHERE id = OLD.organisation_id) THEN
                    RAISE EXCEPTION 'Verification history is kept while the organisation exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER organisation_verification_events_guard BEFORE UPDATE OR DELETE ON organisation_verification_events
                FOR EACH ROW EXECUTE FUNCTION organisation_verification_events_guard();

            -- Organisation evidence: a new document purpose, PDF, JPG or PNG. The purpose column is
            -- widened from 20 to 30 characters to hold it (no table rewrite for a longer varchar).
            ALTER TABLE documents ALTER COLUMN purpose TYPE varchar(30);
            ALTER TABLE documents DROP CONSTRAINT documents_check_0;
            ALTER TABLE documents ADD CONSTRAINT documents_check_0 CHECK (purpose IN ('evidence', 'cv', 'organisation_logo', 'organisation_evidence'));
            ALTER TABLE documents DROP CONSTRAINT documents_check_2;
            ALTER TABLE documents ADD CONSTRAINT documents_check_2 CHECK (
                (purpose IN ('evidence', 'organisation_evidence') AND extension IN ('pdf', 'jpg', 'png'))
                OR (purpose = 'cv' AND extension IN ('pdf', 'docx'))
                OR (purpose = 'organisation_logo' AND extension IN ('jpg', 'png')));
            ALTER TABLE documents DROP CONSTRAINT documents_check_3;
            ALTER TABLE documents ADD CONSTRAINT documents_check_3 CHECK (
                (purpose IN ('evidence', 'organisation_evidence') AND mime_type IN ('application/pdf', 'image/jpeg', 'image/png'))
                OR (purpose = 'cv' AND mime_type IN ('application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'))
                OR (purpose = 'organisation_logo' AND mime_type IN ('image/jpeg', 'image/png')));
        SQL);
    }

    public function down(): void
    {
        // Refuses (documents_check_0) if any organisation evidence documents exist: they are tombstones (D-039).
        DB::unprepared(<<<'SQL'
            ALTER TABLE documents DROP CONSTRAINT documents_check_3;
            ALTER TABLE documents ADD CONSTRAINT documents_check_3 CHECK (
                (purpose = 'evidence' AND mime_type IN ('application/pdf', 'image/jpeg', 'image/png'))
                OR (purpose = 'cv' AND mime_type IN ('application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'))
                OR (purpose = 'organisation_logo' AND mime_type IN ('image/jpeg', 'image/png')));
            ALTER TABLE documents DROP CONSTRAINT documents_check_2;
            ALTER TABLE documents ADD CONSTRAINT documents_check_2 CHECK (
                (purpose = 'evidence' AND extension IN ('pdf', 'jpg', 'png'))
                OR (purpose = 'cv' AND extension IN ('pdf', 'docx'))
                OR (purpose = 'organisation_logo' AND extension IN ('jpg', 'png')));
            ALTER TABLE documents DROP CONSTRAINT documents_check_0;
            ALTER TABLE documents ADD CONSTRAINT documents_check_0 CHECK (purpose IN ('evidence', 'cv', 'organisation_logo'));
            ALTER TABLE documents ALTER COLUMN purpose TYPE varchar(20);
            DROP TRIGGER IF EXISTS organisations_verification_transition_guard ON organisations;
            DROP TRIGGER IF EXISTS organisations_verification_insert_guard ON organisations;
        SQL);
        Schema::dropIfExists('organisation_verification_events');
        Schema::dropIfExists('organisation_verification_requests');
        Schema::dropIfExists('organisation_evidence');
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropIndex(['verification_status']);
            $table->dropColumn(['verification_status', 'verified_at', 'verification_expires_at']);
        });
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS organisations_verification_transition_guard();
            DROP FUNCTION IF EXISTS organisations_verification_insert_guard();
            DROP FUNCTION IF EXISTS organisation_verification_requests_guard();
            DROP FUNCTION IF EXISTS organisation_evidence_guard();
            DROP FUNCTION IF EXISTS organisation_verification_events_guard();
        SQL);
    }
};
