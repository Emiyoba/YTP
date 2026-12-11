<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M7.6b "Organisation libraries and modules" (M7_6_PLAN §4.1, §4.3, D-170, N2, N7 to N9):
 *  - documents: an organisation may own a document (N2). Exactly one owner, or a tombstone with neither;
 *    `uploaded_by` records who uploaded an organisation's file and is cleared when that account goes;
 *  - mentorship_materials: owned by one person or one organisation; `created_by` records who added it;
 *  - mentorship_modules, mentorship_module_items, mentorship_module_assignments and
 *    mentorship_module_item_progress (N7, N8): ordered items, one open assignment per module and mentorship,
 *    and the mentee's done items and answers.
 * No address, location or contact columns. No role or permission changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->foreignUuid('organisation_id')->nullable()->after('user_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignUuid('uploaded_by')->nullable()->after('organisation_id')->constrained('users')->nullOnDelete();
            $table->index('organisation_id');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE documents DROP CONSTRAINT documents_check_8;
            ALTER TABLE documents ADD CONSTRAINT documents_check_8 CHECK (
                user_id IS NOT NULL OR organisation_id IS NOT NULL
                OR (deleted_at IS NOT NULL AND original_name IS NULL AND sha256 IS NULL AND storage_key IS NULL));
            ALTER TABLE documents DROP CONSTRAINT documents_check_9;
            ALTER TABLE documents ADD CONSTRAINT documents_check_9 CHECK (
                (user_id IS NULL AND organisation_id IS NULL) OR (original_name IS NOT NULL AND sha256 IS NOT NULL));
            ALTER TABLE documents ADD CONSTRAINT documents_one_owner_check CHECK (user_id IS NULL OR organisation_id IS NULL);
            -- Only mentorship library files belong to an organisation (M7.6b).
            ALTER TABLE documents ADD CONSTRAINT documents_organisation_purpose_check CHECK (organisation_id IS NULL OR purpose = 'mentorship');

            CREATE OR REPLACE FUNCTION documents_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    -- Only an unstored reservation (never scanned) may be removed; anything
                    -- else stays as a tombstone so audit entries still resolve (D-039).
                    IF OLD.scan_status = 'pending' AND OLD.scan_attempts = 0 AND OLD.deleted_at IS NULL THEN
                        RETURN OLD;
                    END IF;
                    RAISE EXCEPTION 'Documents are kept as tombstones, not deleted (D-039).' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.id <> OLD.id OR NEW.purpose <> OLD.purpose OR NEW.extension <> OLD.extension
                   OR NEW.mime_type <> OLD.mime_type OR NEW.size_bytes <> OLD.size_bytes OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A document''s identity, type and size cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.scan_status <> OLD.scan_status AND NOT (
                    (OLD.scan_status = 'pending' AND NEW.scan_status IN ('clean', 'infected', 'failed'))
                    OR (OLD.scan_status = 'failed' AND NEW.scan_status IN ('pending', 'clean', 'infected'))
                ) THEN
                    RAISE EXCEPTION 'Scan status cannot move from % to % (D-038).', OLD.scan_status, NEW.scan_status USING ERRCODE = 'insufficient_privilege';
                END IF;

                -- A final verdict keeps the record of when, by which scanner version and with what result.
                IF OLD.scan_status IN ('clean', 'infected') AND (NEW.scanned_at IS DISTINCT FROM OLD.scanned_at
                   OR NEW.scanner_version IS DISTINCT FROM OLD.scanner_version OR NEW.threat_name IS DISTINCT FROM OLD.threat_name) THEN
                    RAISE EXCEPTION 'A final scan result cannot change (D-038).' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF OLD.deleted_at IS NOT NULL AND NEW.deleted_at IS DISTINCT FROM OLD.deleted_at THEN
                    RAISE EXCEPTION 'A deleted document cannot be restored.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.storage_key IS DISTINCT FROM OLD.storage_key AND NEW.storage_key IS NOT NULL THEN
                    RAISE EXCEPTION 'A document''s storage key can only be cleared.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                -- The owner (a person or, M7.6b, an organisation), name and hash change only once: cleared
                -- together when the account or the organisation is deleted.
                IF (NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.organisation_id IS DISTINCT FROM OLD.organisation_id)
                   AND NOT (NEW.user_id IS NULL AND NEW.organisation_id IS NULL AND NEW.deleted_at IS NOT NULL) THEN
                    RAISE EXCEPTION 'A document''s owner can only be removed with its tombstone.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF (NEW.original_name IS DISTINCT FROM OLD.original_name OR NEW.sha256 IS DISTINCT FROM OLD.sha256)
                   AND NOT (NEW.user_id IS NULL AND NEW.organisation_id IS NULL AND NEW.original_name IS NULL AND NEW.sha256 IS NULL) THEN
                    RAISE EXCEPTION 'A document''s name and hash cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                -- Who uploaded an organisation's file is only ever cleared (with that account).
                IF NEW.uploaded_by IS DISTINCT FROM OLD.uploaded_by AND NEW.uploaded_by IS NOT NULL THEN
                    RAISE EXCEPTION 'A document''s uploader can only be cleared.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        Schema::table('mentorship_materials', function (Blueprint $table) {
            $table->uuid('owner_user_id')->nullable()->change();
            $table->foreignUuid('owner_organisation_id')->nullable()->after('owner_user_id')->constrained('organisations')->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->after('owner_organisation_id')->constrained('users')->nullOnDelete();
            $table->index(['owner_organisation_id', 'status']);
        });

        Schema::create('mentorship_modules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('owner_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('owner_organisation_id')->nullable()->constrained('organisations')->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->string('description', 1000)->nullable();
            $table->string('objectives', 1000)->nullable();
            $table->unsignedSmallInteger('estimated_minutes')->nullable();
            $table->string('status', 9)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->index(['owner_user_id', 'status']);
            $table->index(['owner_organisation_id', 'status']);
        });

        Schema::create('mentorship_module_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('module_id')->constrained('mentorship_modules')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 10);
            $table->string('title', 150);
            $table->string('body', 4000)->nullable();
            // No action (checked at the end of the statement): a library item used by a module cannot be deleted on its own,
            // but both go together when their owner does.
            $table->foreignUuid('material_id')->nullable()->constrained('mentorship_materials');
            $table->boolean('required')->default(true);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
            $table->index(['module_id', 'archived_at', 'position']);
        });

        Schema::create('mentorship_module_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('module_id')->constrained('mentorship_modules')->cascadeOnDelete();
            $table->foreignUuid('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('assigned_at');
            $table->timestampTz('withdrawn_at')->nullable();
            $table->foreignUuid('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('withdraw_kind', 16)->nullable();
            $table->timestampsTz();
            $table->index(['mentorship_id', 'withdrawn_at']);
        });

        Schema::create('mentorship_module_item_progress', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('assignment_id')->constrained('mentorship_module_assignments')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('mentorship_module_items')->cascadeOnDelete();
            // The mentee's own record: it goes with their account (M7_6_PLAN §4.4).
            $table->foreignUuid('mentee_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('done_at')->nullable();
            $table->string('answer', 2000)->nullable();
            $table->boolean('answer_shared')->default(false);
            $table->timestampTz('shared_at')->nullable();
            $table->timestampsTz();
            $table->unique(['assignment_id', 'item_id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_materials
                ADD CONSTRAINT mentorship_materials_one_owner_check CHECK ((owner_user_id IS NULL) <> (owner_organisation_id IS NULL));

            ALTER TABLE mentorship_modules
                ADD CONSTRAINT mentorship_modules_one_owner_check CHECK ((owner_user_id IS NULL) <> (owner_organisation_id IS NULL)),
                ADD CONSTRAINT mentorship_modules_status_check CHECK (status IN ('draft', 'published', 'archived')),
                ADD CONSTRAINT mentorship_modules_title_check CHECK (length(trim(title)) >= 2),
                ADD CONSTRAINT mentorship_modules_revision_check CHECK (revision >= 1),
                ADD CONSTRAINT mentorship_modules_minutes_check CHECK (estimated_minutes IS NULL OR estimated_minutes BETWEEN 5 AND 6000),
                ADD CONSTRAINT mentorship_modules_published_check CHECK (status = 'draft' OR published_at IS NOT NULL);

            ALTER TABLE mentorship_module_items
                ADD CONSTRAINT mentorship_module_items_kind_check CHECK (kind IN ('topic', 'resource', 'activity', 'reflection', 'discussion')),
                ADD CONSTRAINT mentorship_module_items_resource_check CHECK ((kind = 'resource') = (material_id IS NOT NULL)),
                ADD CONSTRAINT mentorship_module_items_title_check CHECK (length(trim(title)) >= 2);

            CREATE UNIQUE INDEX mentorship_module_assignments_one_open ON mentorship_module_assignments (module_id, mentorship_id) WHERE withdrawn_at IS NULL;
            ALTER TABLE mentorship_module_assignments
                ADD CONSTRAINT mentorship_module_assignments_withdraw_check CHECK ((withdrawn_at IS NULL) = (withdraw_kind IS NULL)
                    AND (withdraw_kind IS NULL OR withdraw_kind IN ('withdrawn', 'mentorship_ended')));

            ALTER TABLE mentorship_module_item_progress
                ADD CONSTRAINT mentorship_module_item_progress_shared_check CHECK (answer_shared = (shared_at IS NOT NULL)),
                ADD CONSTRAINT mentorship_module_item_progress_answer_check CHECK (NOT answer_shared OR answer IS NOT NULL);

            -- Library files belong to the material's owner (a person or an organisation); evidence files to the
            -- person adding them (replaces the M7.6a function).
            CREATE OR REPLACE FUNCTION mentorship_file_guard() RETURNS trigger AS $$
            DECLARE doc record; who_user uuid; who_org uuid;
            BEGIN
                IF NEW.document_id IS NULL THEN RETURN NEW; END IF;
                IF TG_TABLE_NAME = 'mentorship_material_versions' THEN
                    SELECT owner_user_id, owner_organisation_id INTO who_user, who_org FROM mentorship_materials WHERE id = NEW.material_id;
                ELSE
                    who_user := NEW.added_by;
                END IF;
                SELECT purpose, user_id, organisation_id INTO doc FROM documents WHERE id = NEW.document_id;
                IF doc.purpose IS DISTINCT FROM 'mentorship'
                   OR (who_org IS NULL AND doc.user_id IS DISTINCT FROM who_user)
                   OR (who_org IS NOT NULL AND doc.organisation_id IS DISTINCT FROM who_org) THEN
                    RAISE EXCEPTION 'Only the person''s own mentorship files can be used here.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            -- A resource item uses a library item of the module's own owner (N7).
            CREATE OR REPLACE FUNCTION mentorship_module_item_guard() RETURNS trigger AS $$
            DECLARE m record; mat record;
            BEGIN
                IF NEW.material_id IS NULL THEN RETURN NEW; END IF;
                SELECT owner_user_id, owner_organisation_id INTO m FROM mentorship_modules WHERE id = NEW.module_id;
                SELECT owner_user_id, owner_organisation_id INTO mat FROM mentorship_materials WHERE id = NEW.material_id;
                IF m.owner_user_id IS DISTINCT FROM mat.owner_user_id OR m.owner_organisation_id IS DISTINCT FROM mat.owner_organisation_id THEN
                    RAISE EXCEPTION 'A module can use only its owner''s library items.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_module_items_material_guard BEFORE INSERT OR UPDATE OF material_id, module_id ON mentorship_module_items
                FOR EACH ROW EXECUTE FUNCTION mentorship_module_item_guard();

            -- Items of a module that was ever published are archived, never deleted, while the module exists.
            CREATE OR REPLACE FUNCTION mentorship_module_item_delete_guard() RETURNS trigger AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM mentorship_modules WHERE id = OLD.module_id AND published_at IS NOT NULL) THEN
                    RAISE EXCEPTION 'Items of a published module are archived, not deleted.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_module_items_delete_guard BEFORE DELETE ON mentorship_module_items
                FOR EACH ROW EXECUTE FUNCTION mentorship_module_item_delete_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('mentorship_module_item_progress');
        Schema::dropIfExists('mentorship_module_assignments');
        Schema::dropIfExists('mentorship_module_items');
        Schema::dropIfExists('mentorship_modules');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS mentorship_module_item_delete_guard();
            DROP FUNCTION IF EXISTS mentorship_module_item_guard();
            CREATE OR REPLACE FUNCTION mentorship_file_guard() RETURNS trigger AS $$
            DECLARE doc record; who uuid;
            BEGIN
                IF NEW.document_id IS NULL THEN RETURN NEW; END IF;
                IF TG_TABLE_NAME = 'mentorship_material_versions' THEN
                    SELECT owner_user_id INTO who FROM mentorship_materials WHERE id = NEW.material_id;
                ELSE
                    who := NEW.added_by;
                END IF;
                SELECT purpose, user_id INTO doc FROM documents WHERE id = NEW.document_id;
                IF doc.purpose IS DISTINCT FROM 'mentorship' OR doc.user_id IS DISTINCT FROM who THEN
                    RAISE EXCEPTION 'Only the person''s own mentorship files can be used here.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            -- Refuses if any organisation-owned material exists (the owner column becomes required again).
            ALTER TABLE mentorship_materials DROP CONSTRAINT mentorship_materials_one_owner_check;
        SQL);
        Schema::table('mentorship_materials', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('owner_organisation_id');
            $table->uuid('owner_user_id')->nullable(false)->change();
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION documents_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    -- Only an unstored reservation (never scanned) may be removed; anything
                    -- else stays as a tombstone so audit entries still resolve (D-039).
                    IF OLD.scan_status = 'pending' AND OLD.scan_attempts = 0 AND OLD.deleted_at IS NULL THEN
                        RETURN OLD;
                    END IF;
                    RAISE EXCEPTION 'Documents are kept as tombstones, not deleted (D-039).' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.id <> OLD.id OR NEW.purpose <> OLD.purpose OR NEW.extension <> OLD.extension
                   OR NEW.mime_type <> OLD.mime_type OR NEW.size_bytes <> OLD.size_bytes OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A document''s identity, type and size cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.scan_status <> OLD.scan_status AND NOT (
                    (OLD.scan_status = 'pending' AND NEW.scan_status IN ('clean', 'infected', 'failed'))
                    OR (OLD.scan_status = 'failed' AND NEW.scan_status IN ('pending', 'clean', 'infected'))
                ) THEN
                    RAISE EXCEPTION 'Scan status cannot move from % to % (D-038).', OLD.scan_status, NEW.scan_status USING ERRCODE = 'insufficient_privilege';
                END IF;

                -- A final verdict keeps the record of when, by which scanner version and with what result.
                IF OLD.scan_status IN ('clean', 'infected') AND (NEW.scanned_at IS DISTINCT FROM OLD.scanned_at
                   OR NEW.scanner_version IS DISTINCT FROM OLD.scanner_version OR NEW.threat_name IS DISTINCT FROM OLD.threat_name) THEN
                    RAISE EXCEPTION 'A final scan result cannot change (D-038).' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF OLD.deleted_at IS NOT NULL AND NEW.deleted_at IS DISTINCT FROM OLD.deleted_at THEN
                    RAISE EXCEPTION 'A deleted document cannot be restored.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.storage_key IS DISTINCT FROM OLD.storage_key AND NEW.storage_key IS NOT NULL THEN
                    RAISE EXCEPTION 'A document''s storage key can only be cleared.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                -- The owner, name and hash change only once: cleared together when the account is deleted.
                IF NEW.user_id IS DISTINCT FROM OLD.user_id AND NOT (NEW.user_id IS NULL AND NEW.deleted_at IS NOT NULL) THEN
                    RAISE EXCEPTION 'A document''s owner can only be removed with its tombstone.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF (NEW.original_name IS DISTINCT FROM OLD.original_name OR NEW.sha256 IS DISTINCT FROM OLD.sha256)
                   AND NOT (NEW.user_id IS NULL AND NEW.original_name IS NULL AND NEW.sha256 IS NULL) THEN
                    RAISE EXCEPTION 'A document''s name and hash cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            -- Refuses (documents_check_8) if an organisation-owned live document exists.
            ALTER TABLE documents DROP CONSTRAINT documents_organisation_purpose_check;
            ALTER TABLE documents DROP CONSTRAINT documents_one_owner_check;
            ALTER TABLE documents DROP CONSTRAINT documents_check_9;
            ALTER TABLE documents ADD CONSTRAINT documents_check_9 CHECK ((user_id IS NULL) OR (original_name IS NOT NULL AND sha256 IS NOT NULL));
            ALTER TABLE documents DROP CONSTRAINT documents_check_8;
            ALTER TABLE documents ADD CONSTRAINT documents_check_8 CHECK (user_id IS NOT NULL
                OR (deleted_at IS NOT NULL AND original_name IS NULL AND sha256 IS NULL AND storage_key IS NULL));
        SQL);
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('uploaded_by');
            $table->dropConstrainedForeignId('organisation_id');
        });
    }
};
