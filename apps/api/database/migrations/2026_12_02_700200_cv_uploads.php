<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M2 Stage 7 checkpoint 7.3: uploaded CVs (M2_PLAN §1f, D-041, D-094).
 *
 * - When an upload's reservation is removed (its storage write failed), the CV's pointer to it is
 *   cleared (ON DELETE SET NULL of that one column) instead of blocking the clean-up.
 * - CV files (`purpose = cv`) can never be attached as evidence: the evidence insert guard now also
 *   requires `purpose = evidence`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE cvs DROP CONSTRAINT cvs_pending_document_id_user_id_foreign;
            ALTER TABLE cvs ADD CONSTRAINT cvs_pending_document_id_user_id_foreign
                FOREIGN KEY (pending_document_id, user_id) REFERENCES documents (id, user_id)
                ON DELETE SET NULL (pending_document_id);
        SQL);
        // File types by purpose: evidence stays PDF, JPG or PNG; CVs are PDF or DOCX (M2_PLAN §4).
        $this->typeChecks(
            "(purpose = 'evidence' AND extension IN ('pdf', 'jpg', 'png')) OR (purpose = 'cv' AND extension IN ('pdf', 'docx'))",
            "(purpose = 'evidence' AND mime_type IN ('application/pdf', 'image/jpeg', 'image/png'))
                OR (purpose = 'cv' AND mime_type IN ('application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'))",
        );
        $this->evidenceGuard(true);
    }

    /** Replaces checks 2 (extension) and 3 (content type) of migration 600100, keeping their names. */
    private function typeChecks(string $extension, string $mime): void
    {
        DB::statement('ALTER TABLE documents DROP CONSTRAINT documents_check_2');
        DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_check_2 CHECK ({$extension})");
        DB::statement('ALTER TABLE documents DROP CONSTRAINT documents_check_3');
        DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_check_3 CHECK ({$mime})");
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE cvs DROP CONSTRAINT cvs_pending_document_id_user_id_foreign;
            ALTER TABLE cvs ADD CONSTRAINT cvs_pending_document_id_user_id_foreign
                FOREIGN KEY (pending_document_id, user_id) REFERENCES documents (id, user_id);
        SQL);
        $this->typeChecks("extension IN ('pdf', 'jpg', 'png')", "mime_type IN ('application/pdf', 'image/jpeg', 'image/png')");
        $this->evidenceGuard(false);
    }

    /** The talent_evidence insert guard of migration 600200, with (or without) the purpose check. */
    private function evidenceGuard(bool $evidenceOnly): void
    {
        $purpose = $evidenceOnly ? " OR doc.purpose <> 'evidence'" : '';
        $select = $evidenceOnly ? 'scan_status, deleted_at, user_id, purpose' : 'scan_status, deleted_at, user_id';
        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION talent_evidence_guard() RETURNS trigger AS \$\$
            DECLARE
                doc RECORD;
                record_table text;
                record_owner uuid;
                linked integer;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'Evidence links cannot be changed; remove and attach again.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                SELECT {$select} INTO doc FROM documents WHERE id = NEW.document_id FOR SHARE;
                IF NOT FOUND OR doc.user_id IS DISTINCT FROM NEW.user_id OR doc.deleted_at IS NOT NULL OR doc.scan_status <> 'clean'{$purpose} THEN
                    RAISE EXCEPTION 'Only a clean document of the same user can be attached (D-038).' USING ERRCODE = 'insufficient_privilege';
                END IF;

                record_table := CASE NEW.record_type
                    WHEN 'education' THEN 'talent_education'
                    WHEN 'certification' THEN 'talent_certifications'
                    WHEN 'experience' THEN 'talent_experiences'
                    WHEN 'project' THEN 'talent_projects'
                END;
                EXECUTE format('SELECT user_id FROM %I WHERE id = \$1 FOR UPDATE', record_table) INTO record_owner USING NEW.record_id;
                IF record_owner IS NULL OR record_owner <> NEW.user_id THEN
                    RAISE EXCEPTION 'Evidence can only be attached to a record of the same user.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                SELECT count(*) INTO linked FROM talent_evidence WHERE record_type = NEW.record_type AND record_id = NEW.record_id;
                IF linked >= 5 THEN
                    RAISE EXCEPTION 'A record can have at most five supporting documents.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;
        SQL);
    }
};
