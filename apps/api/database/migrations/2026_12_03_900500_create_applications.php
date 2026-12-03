<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3.5 (D-102, M3_PLAN §M3.5): applications and the recruitment workflow.
 *  - applications keep a fixed copy of what was sent (CV, cover note, answers, profile snapshot);
 *    one per person per posting; only while the posting is open; content never changes after
 *    sending, except anonymisation under the retention rule (item D5);
 *  - statuses: submitted → under_review → shortlisted → selected | unsuccessful; withdrawn by the
 *    applicant before a final decision;
 *  - application_documents: up to 5 clean supporting documents, attached at sending only;
 *  - application_events (status history) and application_views (each opening of a file by the
 *    organisation, shown to the applicant) are append-only;
 *  - application_notes: internal notes, deleted with the application.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('posting_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('status', 15)->default('submitted');
            // The CV sent: a builder CV's content is copied here; an uploaded CV keeps its file.
            $table->foreignUuid('cv_version_id')->nullable()->constrained('cv_versions')->nullOnDelete();
            $table->string('cv_title', 80)->nullable();
            $table->string('cv_source', 12)->nullable();
            $table->json('cv_content')->nullable();
            $table->foreignUuid('cv_document_id')->nullable()->constrained('documents')->restrictOnDelete();
            $table->text('cover_note')->nullable();
            $table->jsonb('answers')->nullable();
            $table->jsonb('profile_snapshot')->nullable();
            $table->timestampTz('submitted_at');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestampTz('anonymised_at')->nullable();
            $table->timestampsTz();

            $table->unique(['posting_id', 'user_id']);
            $table->index(['user_id', 'submitted_at']);
            $table->index(['posting_id', 'status']);
        });

        Schema::create('application_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('application_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('document_id')->constrained('documents')->restrictOnDelete();
            $table->smallInteger('position')->default(0);
            $table->unique(['application_id', 'document_id']);
            $table->index('document_id');
        });

        Schema::create('application_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('application_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 15)->nullable();
            $table->string('to_status', 15);
            $table->string('actor_kind', 15);
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['application_id', 'created_at']);
        });

        Schema::create('application_views', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('application_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('viewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resource', 10);
            $table->uuid('document_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['application_id', 'created_at']);
        });

        Schema::create('application_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('application_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['application_id', 'created_at']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE applications
                ADD CONSTRAINT applications_status_check CHECK (status IN ('submitted', 'under_review', 'shortlisted', 'selected', 'unsuccessful', 'withdrawn')),
                ADD CONSTRAINT applications_cover_note_check CHECK (cover_note IS NULL OR char_length(cover_note) <= 3000),
                ADD CONSTRAINT applications_answers_check CHECK (answers IS NULL OR (jsonb_typeof(answers) = 'array' AND jsonb_array_length(answers) <= 5)),
                ADD CONSTRAINT applications_cv_source_check CHECK (cv_source IS NULL OR cv_source IN ('builder', 'upload')),
                ADD CONSTRAINT applications_cv_check CHECK (anonymised_at IS NOT NULL OR (cv_source = 'builder' AND cv_content IS NOT NULL)
                    OR (cv_source = 'upload' AND cv_document_id IS NOT NULL)),
                ADD CONSTRAINT applications_applicant_check CHECK (user_id IS NOT NULL OR anonymised_at IS NOT NULL),
                ADD CONSTRAINT applications_withdrawn_check CHECK ((status = 'withdrawn') = (withdrawn_at IS NOT NULL)),
                ADD CONSTRAINT applications_decided_check CHECK ((status IN ('selected', 'unsuccessful')) = (decided_at IS NOT NULL));
            ALTER TABLE application_events
                ADD CONSTRAINT application_events_actor_check CHECK (actor_kind IN ('applicant', 'organisation', 'system'));
            ALTER TABLE application_views
                ADD CONSTRAINT application_views_resource_check CHECK (resource IN ('cv', 'document'));
            ALTER TABLE application_notes
                ADD CONSTRAINT application_notes_body_check CHECK (char_length(btrim(body)) >= 1 AND char_length(body) <= 2000);

            -- Sending: only to an open posting, as a new submission. Afterwards the content is fixed,
            -- the status moves only forward, and anonymisation only clears.
            CREATE OR REPLACE FUNCTION applications_guard() RETURNS trigger AS $$
            DECLARE
                p record;
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    SELECT status, closes_at INTO p FROM postings WHERE id = NEW.posting_id FOR SHARE;
                    IF p.status IS DISTINCT FROM 'published' OR p.closes_at <= now() THEN
                        RAISE EXCEPTION 'Applications are accepted only while the posting is open.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.status <> 'submitted' OR NEW.anonymised_at IS NOT NULL OR NEW.user_id IS NULL THEN
                        RAISE EXCEPTION 'A new application starts as submitted.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                IF NEW.posting_id <> OLD.posting_id OR NEW.submitted_at <> OLD.submitted_at OR NEW.created_at <> OLD.created_at
                   OR (NEW.user_id IS DISTINCT FROM OLD.user_id AND NEW.user_id IS NOT NULL) THEN
                    RAISE EXCEPTION 'An application cannot move.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.anonymised_at IS DISTINCT FROM OLD.anonymised_at THEN
                    IF OLD.anonymised_at IS NOT NULL THEN
                        RAISE EXCEPTION 'Anonymisation cannot be undone.' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    IF NEW.user_id IS NOT NULL OR NEW.cover_note IS NOT NULL OR NEW.answers IS NOT NULL OR NEW.profile_snapshot IS NOT NULL
                       OR NEW.cv_content IS NOT NULL OR NEW.cv_document_id IS NOT NULL OR NEW.cv_title IS NOT NULL OR NEW.cv_version_id IS NOT NULL THEN
                        RAISE EXCEPTION 'Anonymisation must clear the personal content.' USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF NEW.cover_note IS DISTINCT FROM OLD.cover_note OR NEW.answers IS DISTINCT FROM OLD.answers
                   OR NEW.profile_snapshot IS DISTINCT FROM OLD.profile_snapshot OR NEW.cv_content::text IS DISTINCT FROM OLD.cv_content::text
                   OR NEW.cv_document_id IS DISTINCT FROM OLD.cv_document_id OR NEW.cv_title IS DISTINCT FROM OLD.cv_title
                   OR NEW.cv_source IS DISTINCT FROM OLD.cv_source
                   OR (NEW.cv_version_id IS DISTINCT FROM OLD.cv_version_id AND NEW.cv_version_id IS NOT NULL) THEN
                    RAISE EXCEPTION 'A sent application cannot be changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.status <> OLD.status AND NOT (
                    (OLD.status = 'submitted' AND NEW.status IN ('under_review', 'shortlisted', 'unsuccessful', 'withdrawn'))
                    OR (OLD.status = 'under_review' AND NEW.status IN ('shortlisted', 'unsuccessful', 'withdrawn'))
                    OR (OLD.status = 'shortlisted' AND NEW.status IN ('selected', 'unsuccessful', 'withdrawn'))
                ) THEN
                    RAISE EXCEPTION 'An application cannot move from % to %.', OLD.status, NEW.status USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER applications_guard BEFORE INSERT OR UPDATE ON applications
                FOR EACH ROW EXECUTE FUNCTION applications_guard();

            -- Supporting documents: clean evidence documents of the applicant, attached only while the
            -- application is new and not anonymised; never changed afterwards (removed only by
            -- anonymisation or with the application).
            CREATE OR REPLACE FUNCTION application_documents_guard() RETURNS trigger AS $$
            DECLARE
                a record;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'Attached documents cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                SELECT user_id, status, anonymised_at INTO a FROM applications WHERE id = NEW.application_id;
                IF a.status <> 'submitted' OR a.anonymised_at IS NOT NULL OR NOT EXISTS (
                    SELECT 1 FROM documents d WHERE d.id = NEW.document_id AND d.user_id = a.user_id AND d.purpose = 'evidence'
                        AND d.scan_status = 'clean' AND d.deleted_at IS NULL) THEN
                    RAISE EXCEPTION 'Only the applicant''s clean documents can be attached when sending.' USING ERRCODE = 'check_violation';
                END IF;
                IF (SELECT count(*) FROM application_documents WHERE application_id = NEW.application_id) >= 5 THEN
                    RAISE EXCEPTION 'At most 5 documents can be attached.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER application_documents_guard BEFORE INSERT OR UPDATE ON application_documents
                FOR EACH ROW EXECUTE FUNCTION application_documents_guard();

            -- A document used by an application that is not anonymised is never turned into a
            -- tombstone (the organisation must still be able to open what it received).
            CREATE OR REPLACE FUNCTION documents_application_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.deleted_at IS NOT NULL AND OLD.deleted_at IS NULL AND NEW.user_id IS NOT NULL AND (
                    EXISTS (SELECT 1 FROM application_documents ad JOIN applications a ON a.id = ad.application_id
                            WHERE ad.document_id = OLD.id AND a.anonymised_at IS NULL)
                    OR EXISTS (SELECT 1 FROM applications a WHERE a.cv_document_id = OLD.id AND a.anonymised_at IS NULL)) THEN
                    RAISE EXCEPTION 'This document was sent with an application and is kept with it.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER documents_application_guard BEFORE UPDATE OF deleted_at ON documents
                FOR EACH ROW EXECUTE FUNCTION documents_application_guard();

            -- History and the view log are append-only. The one update allowed clears the person column
            -- named by the trigger argument (a deleted account, foreign key SET NULL); rows go with the
            -- application.
            CREATE OR REPLACE FUNCTION application_log_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF (to_jsonb(NEW) ->> TG_ARGV[0]) IS NULL
                       AND (to_jsonb(NEW) - TG_ARGV[0]) = (to_jsonb(OLD) - TG_ARGV[0]) THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'Application history cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF EXISTS (SELECT 1 FROM applications WHERE id = OLD.application_id) THEN
                    RAISE EXCEPTION 'Application history is kept while the application exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER application_events_guard BEFORE UPDATE OR DELETE ON application_events
                FOR EACH ROW EXECUTE FUNCTION application_log_guard('actor_id');
            CREATE TRIGGER application_views_guard BEFORE UPDATE OR DELETE ON application_views
                FOR EACH ROW EXECUTE FUNCTION application_log_guard('viewer_id');
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS documents_application_guard ON documents;');
        Schema::dropIfExists('application_notes');
        Schema::dropIfExists('application_views');
        Schema::dropIfExists('application_events');
        Schema::dropIfExists('application_documents');
        Schema::dropIfExists('applications');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS applications_guard();
            DROP FUNCTION IF EXISTS application_documents_guard();
            DROP FUNCTION IF EXISTS documents_application_guard();
            DROP FUNCTION IF EXISTS application_log_guard();
        SQL);
    }
};
