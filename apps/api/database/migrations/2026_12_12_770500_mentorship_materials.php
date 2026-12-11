<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M7.6a "Personal library" (M7_6_PLAN §4.1, D-170, N1 to N12):
 *  - documents: a new purpose `mentorship` (PDF, JPG or PNG), for library files and milestone evidence;
 *  - mentorship_materials: a mentor's own files and links, with the usage declaration (§4.6);
 *  - mentorship_material_versions: append-only, under the M7.5 history guard; a share serves the current one;
 *  - mentorship_material_shares: one open share per material and mentorship;
 *  - mentorship_material_progress: when the mentee first opened it and marked it done (N12);
 *  - mentorship_milestone_evidence: up to 3 open files or links per milestone (N10).
 * No address, location or contact columns. No role or permission changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE documents DROP CONSTRAINT documents_check_0;
            ALTER TABLE documents ADD CONSTRAINT documents_check_0 CHECK (purpose IN ('evidence', 'cv', 'organisation_logo', 'organisation_evidence', 'mentorship'));
            ALTER TABLE documents DROP CONSTRAINT documents_check_2;
            ALTER TABLE documents ADD CONSTRAINT documents_check_2 CHECK (
                (purpose IN ('evidence', 'organisation_evidence', 'mentorship') AND extension IN ('pdf', 'jpg', 'png'))
                OR (purpose = 'cv' AND extension IN ('pdf', 'docx'))
                OR (purpose = 'organisation_logo' AND extension IN ('jpg', 'png')));
            ALTER TABLE documents DROP CONSTRAINT documents_check_3;
            ALTER TABLE documents ADD CONSTRAINT documents_check_3 CHECK (
                (purpose IN ('evidence', 'organisation_evidence', 'mentorship') AND mime_type IN ('application/pdf', 'image/jpeg', 'image/png'))
                OR (purpose = 'cv' AND mime_type IN ('application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'))
                OR (purpose = 'organisation_logo' AND mime_type IN ('image/jpeg', 'image/png')));
        SQL);

        Schema::create('mentorship_materials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 4);
            $table->string('title', 150);
            $table->string('description', 1000)->nullable();
            $table->foreignUuid('topic_id')->nullable()->constrained('mentor_topics')->nullOnDelete();
            $table->string('usage', 12);
            $table->string('licence', 100)->nullable();
            $table->string('status', 8)->default('active');
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();
            $table->index(['owner_user_id', 'status']);
        });

        Schema::create('mentorship_material_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('material_id')->constrained('mentorship_materials')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignUuid('document_id')->nullable()->unique()->constrained('documents')->restrictOnDelete();
            $table->string('url', 500)->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['material_id', 'version']);
        });

        Schema::create('mentorship_material_shares', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('material_id')->constrained('mentorship_materials')->cascadeOnDelete();
            $table->foreignUuid('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('shared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('shared_at');
            $table->timestampTz('withdrawn_at')->nullable();
            $table->foreignUuid('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('withdraw_kind', 16)->nullable();
            $table->timestampsTz();
            $table->index(['mentorship_id', 'withdrawn_at']);
        });

        Schema::create('mentorship_material_progress', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('share_id')->unique()->constrained('mentorship_material_shares')->cascadeOnDelete();
            $table->foreignUuid('mentee_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('first_opened_at')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('mentorship_milestone_evidence', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('milestone_id')->constrained('mentorship_milestones')->cascadeOnDelete();
            $table->foreignUuid('document_id')->nullable()->unique()->constrained('documents')->restrictOnDelete();
            $table->string('url', 500)->nullable();
            $table->string('label', 150);
            // The uploader's evidence goes with their account (M7_6_PLAN §4.4).
            $table->foreignUuid('added_by')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('removed_at')->nullable();
            $table->timestampsTz();
            $table->index(['milestone_id', 'removed_at']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_materials
                ADD CONSTRAINT mentorship_materials_kind_check CHECK (kind IN ('file', 'link')),
                ADD CONSTRAINT mentorship_materials_usage_check CHECK (usage IN ('own', 'permission', 'open_licence')),
                ADD CONSTRAINT mentorship_materials_licence_check CHECK ((usage = 'open_licence') = (licence IS NOT NULL AND length(trim(licence)) > 0)),
                ADD CONSTRAINT mentorship_materials_status_check CHECK (status IN ('active', 'archived')),
                ADD CONSTRAINT mentorship_materials_title_check CHECK (length(trim(title)) >= 2),
                ADD CONSTRAINT mentorship_materials_version_check CHECK (version >= 1);

            ALTER TABLE mentorship_material_versions
                ADD CONSTRAINT mentorship_material_versions_source_check CHECK ((document_id IS NULL) <> (url IS NULL)),
                ADD CONSTRAINT mentorship_material_versions_url_check CHECK (url IS NULL OR url LIKE 'https://%');

            CREATE UNIQUE INDEX mentorship_material_shares_one_open ON mentorship_material_shares (material_id, mentorship_id) WHERE withdrawn_at IS NULL;
            ALTER TABLE mentorship_material_shares
                ADD CONSTRAINT mentorship_material_shares_withdraw_check CHECK ((withdrawn_at IS NULL) = (withdraw_kind IS NULL)
                    AND (withdraw_kind IS NULL OR withdraw_kind IN ('withdrawn', 'mentorship_ended')));

            ALTER TABLE mentorship_milestone_evidence
                ADD CONSTRAINT mentorship_milestone_evidence_source_check CHECK ((document_id IS NULL) <> (url IS NULL)),
                ADD CONSTRAINT mentorship_milestone_evidence_url_check CHECK (url IS NULL OR url LIKE 'https://%');

            -- Versions are history: kept while their material exists (M7.5 guard).
            CREATE TRIGGER mentorship_material_versions_guard BEFORE UPDATE OR DELETE ON mentorship_material_versions
                FOR EACH ROW EXECUTE FUNCTION mentorship_history_guard('mentorship_materials', 'material_id');

            -- Library and evidence files must be `mentorship` documents owned by the person adding them.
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
            CREATE TRIGGER mentorship_material_versions_file_guard BEFORE INSERT ON mentorship_material_versions
                FOR EACH ROW EXECUTE FUNCTION mentorship_file_guard();
            CREATE TRIGGER mentorship_milestone_evidence_file_guard BEFORE INSERT ON mentorship_milestone_evidence
                FOR EACH ROW EXECUTE FUNCTION mentorship_file_guard();

            -- At most 3 open evidence items per milestone (N10), and none removed once it is achieved.
            CREATE OR REPLACE FUNCTION mentorship_milestone_evidence_guard() RETURNS trigger AS $$
            DECLARE open_count integer; state text;
            BEGIN
                PERFORM 1 FROM mentorship_milestones WHERE id = NEW.milestone_id FOR UPDATE;
                SELECT status INTO state FROM mentorship_milestones WHERE id = NEW.milestone_id;
                IF TG_OP = 'INSERT' THEN
                    SELECT count(*) INTO open_count FROM mentorship_milestone_evidence WHERE milestone_id = NEW.milestone_id AND removed_at IS NULL;
                    IF open_count >= 3 THEN
                        RAISE EXCEPTION 'A milestone can have at most 3 pieces of evidence.' USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF OLD.removed_at IS NULL AND NEW.removed_at IS NOT NULL AND state = 'achieved' THEN
                    RAISE EXCEPTION 'Evidence on an achieved milestone is kept.' USING ERRCODE = 'insufficient_privilege';
                ELSIF NEW.milestone_id <> OLD.milestone_id OR NEW.document_id IS DISTINCT FROM OLD.document_id OR NEW.url IS DISTINCT FROM OLD.url THEN
                    RAISE EXCEPTION 'Evidence cannot be changed, only removed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_milestone_evidence_guard BEFORE INSERT OR UPDATE ON mentorship_milestone_evidence
                FOR EACH ROW EXECUTE FUNCTION mentorship_milestone_evidence_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('mentorship_milestone_evidence');
        Schema::dropIfExists('mentorship_material_progress');
        Schema::dropIfExists('mentorship_material_shares');
        Schema::dropIfExists('mentorship_material_versions');
        Schema::dropIfExists('mentorship_materials');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS mentorship_milestone_evidence_guard();
            DROP FUNCTION IF EXISTS mentorship_file_guard();
            -- Refuses (documents_check_0) if any mentorship documents exist: they are tombstones (D-039).
            ALTER TABLE documents DROP CONSTRAINT documents_check_3;
            ALTER TABLE documents ADD CONSTRAINT documents_check_3 CHECK (
                (purpose IN ('evidence', 'organisation_evidence') AND mime_type IN ('application/pdf', 'image/jpeg', 'image/png'))
                OR (purpose = 'cv' AND mime_type IN ('application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'))
                OR (purpose = 'organisation_logo' AND mime_type IN ('image/jpeg', 'image/png')));
            ALTER TABLE documents DROP CONSTRAINT documents_check_2;
            ALTER TABLE documents ADD CONSTRAINT documents_check_2 CHECK (
                (purpose IN ('evidence', 'organisation_evidence') AND extension IN ('pdf', 'jpg', 'png'))
                OR (purpose = 'cv' AND extension IN ('pdf', 'docx'))
                OR (purpose = 'organisation_logo' AND extension IN ('jpg', 'png')));
            ALTER TABLE documents DROP CONSTRAINT documents_check_0;
            ALTER TABLE documents ADD CONSTRAINT documents_check_0 CHECK (purpose IN ('evidence', 'cv', 'organisation_logo', 'organisation_evidence'));
        SQL);
    }
};
