<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 6 checkpoint 6.3: evidence links (M2_PLAN §1e, D-038, D-039, D-088).
 *
 * A link attaches one of a user's clean documents to one of that user's
 * education, certification, experience or project records. The database
 * enforces what the API checks:
 * - a link points only at a clean, undeleted document of the same user (the
 *   composite key and the insert trigger, which locks the document FOR SHARE);
 * - the record exists and belongs to the same user; at most five links per
 *   record (the trigger locks the record row, so concurrent attaches queue);
 * - links never change; deleting a record removes its links;
 * - a linked document cannot be turned into a tombstone (D-039: in use).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_evidence', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('document_id');
            $table->string('record_type', 20);
            $table->uuid('record_id');
            $table->timestampTz('created_at')->useCurrent();

            // The document must belong to the same user (documents has a unique (id, user_id)).
            $table->foreign(['document_id', 'user_id'])->references(['id', 'user_id'])->on('documents');
            $table->unique(['document_id', 'record_type', 'record_id']);
            $table->index(['record_type', 'record_id']);
            $table->index('user_id');
        });

        DB::statement("ALTER TABLE talent_evidence ADD CONSTRAINT talent_evidence_record_type_check CHECK (record_type IN ('education', 'certification', 'experience', 'project'))");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION talent_evidence_guard() RETURNS trigger AS $$
            DECLARE
                doc RECORD;
                record_table text;
                record_owner uuid;
                linked integer;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'Evidence links cannot be changed; remove and attach again.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                SELECT scan_status, deleted_at, user_id INTO doc FROM documents WHERE id = NEW.document_id FOR SHARE;
                IF NOT FOUND OR doc.user_id IS DISTINCT FROM NEW.user_id OR doc.deleted_at IS NOT NULL OR doc.scan_status <> 'clean' THEN
                    RAISE EXCEPTION 'Only a clean document of the same user can be attached (D-038).' USING ERRCODE = 'insufficient_privilege';
                END IF;

                record_table := CASE NEW.record_type
                    WHEN 'education' THEN 'talent_education'
                    WHEN 'certification' THEN 'talent_certifications'
                    WHEN 'experience' THEN 'talent_experiences'
                    WHEN 'project' THEN 'talent_projects'
                END;
                -- Locks the record row, so concurrent attaches to one record are counted one at a time.
                EXECUTE format('SELECT user_id FROM %I WHERE id = $1 FOR UPDATE', record_table) INTO record_owner USING NEW.record_id;
                IF record_owner IS NULL OR record_owner <> NEW.user_id THEN
                    RAISE EXCEPTION 'Evidence can only be attached to a record of the same user.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                SELECT count(*) INTO linked FROM talent_evidence WHERE record_type = NEW.record_type AND record_id = NEW.record_id;
                IF linked >= 5 THEN
                    RAISE EXCEPTION 'A record can have at most five supporting documents.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER talent_evidence_guard BEFORE INSERT OR UPDATE ON talent_evidence
                FOR EACH ROW EXECUTE FUNCTION talent_evidence_guard();

            CREATE OR REPLACE FUNCTION talent_evidence_remove_for_record() RETURNS trigger AS $$
            BEGIN
                DELETE FROM talent_evidence WHERE record_type = TG_ARGV[0] AND record_id = OLD.id;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER talent_education_evidence_cleanup AFTER DELETE ON talent_education
                FOR EACH ROW EXECUTE FUNCTION talent_evidence_remove_for_record('education');
            CREATE TRIGGER talent_certifications_evidence_cleanup AFTER DELETE ON talent_certifications
                FOR EACH ROW EXECUTE FUNCTION talent_evidence_remove_for_record('certification');
            CREATE TRIGGER talent_experiences_evidence_cleanup AFTER DELETE ON talent_experiences
                FOR EACH ROW EXECUTE FUNCTION talent_evidence_remove_for_record('experience');
            CREATE TRIGGER talent_projects_evidence_cleanup AFTER DELETE ON talent_projects
                FOR EACH ROW EXECUTE FUNCTION talent_evidence_remove_for_record('project');

            CREATE OR REPLACE FUNCTION documents_in_use_guard() RETURNS trigger AS $$
            BEGIN
                IF OLD.deleted_at IS NULL AND NEW.deleted_at IS NOT NULL
                   AND EXISTS (SELECT 1 FROM talent_evidence WHERE document_id = OLD.id) THEN
                    RAISE EXCEPTION 'A document attached as evidence cannot be deleted (D-039).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER documents_in_use_guard BEFORE UPDATE OF deleted_at ON documents
                FOR EACH ROW EXECUTE FUNCTION documents_in_use_guard();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS documents_in_use_guard ON documents;
            DROP TRIGGER IF EXISTS talent_education_evidence_cleanup ON talent_education;
            DROP TRIGGER IF EXISTS talent_certifications_evidence_cleanup ON talent_certifications;
            DROP TRIGGER IF EXISTS talent_experiences_evidence_cleanup ON talent_experiences;
            DROP TRIGGER IF EXISTS talent_projects_evidence_cleanup ON talent_projects;
        SQL);
        Schema::dropIfExists('talent_evidence');
        DB::unprepared('DROP FUNCTION IF EXISTS talent_evidence_guard(); DROP FUNCTION IF EXISTS talent_evidence_remove_for_record(); DROP FUNCTION IF EXISTS documents_in_use_guard();');
    }
};
