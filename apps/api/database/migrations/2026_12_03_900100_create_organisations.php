<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3.1 (D-102, M3_PLAN §M3.1): employer organisations, their members (owner or recruiter) and
 * invitations. Guards in the database:
 *  - an organisation always keeps at least one owner (unless the organisation itself is deleted);
 *  - a person belongs to at most 3 organisations;
 *  - organisation logos are a new document purpose (PNG or JPG only), scanned like every upload.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 150);
            $table->string('type', 20);
            $table->text('description')->nullable();
            $table->foreignUuid('industry_id')->nullable()->constrained('industries')->nullOnDelete();
            $table->foreignUuid('province_id')->nullable()->constrained('provinces')->nullOnDelete();
            $table->string('town', 100)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('contact_email', 254);
            $table->string('contact_phone', 20)->nullable();
            $table->foreignUuid('logo_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index('name');
        });

        Schema::create('organisation_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('joined_at')->useCurrent();
            $table->timestampsTz();

            $table->unique(['organisation_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('organisation_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('email', 254);
            $table->string('role', 20);
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('declined_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->index('email');
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE organisations
                ADD CONSTRAINT organisations_type_check CHECK (type IN ('company', 'ngo', 'government', 'education', 'informal')),
                ADD CONSTRAINT organisations_name_check CHECK (char_length(btrim(name)) >= 2),
                ADD CONSTRAINT organisations_description_check CHECK (description IS NULL OR char_length(description) <= 3000),
                ADD CONSTRAINT organisations_website_check CHECK (website IS NULL OR website LIKE 'https://%');

            ALTER TABLE organisation_members
                ADD CONSTRAINT organisation_members_role_check CHECK (role IN ('owner', 'recruiter'));

            ALTER TABLE organisation_invitations
                ADD CONSTRAINT organisation_invitations_role_check CHECK (role IN ('owner', 'recruiter')),
                ADD CONSTRAINT organisation_invitations_email_check CHECK (email = lower(email)),
                ADD CONSTRAINT organisation_invitations_outcome_check CHECK (num_nonnulls(accepted_at, declined_at, revoked_at) <= 1);

            -- One open invitation per organisation and address.
            CREATE UNIQUE INDEX organisation_invitations_open_unique ON organisation_invitations (organisation_id, email)
                WHERE accepted_at IS NULL AND declined_at IS NULL AND revoked_at IS NULL;

            -- Every organisation keeps an owner. The organisation row is locked first, so two owners
            -- stepping down at the same time are handled one after the other. Deleting the
            -- organisation itself (cascade) is allowed.
            CREATE OR REPLACE FUNCTION organisation_members_owner_guard() RETURNS trigger AS $$
            BEGIN
                IF OLD.role <> 'owner' OR (TG_OP = 'UPDATE' AND NEW.role = 'owner') THEN
                    RETURN COALESCE(NEW, OLD);
                END IF;
                PERFORM 1 FROM organisations WHERE id = OLD.organisation_id FOR UPDATE;
                IF NOT FOUND THEN
                    RETURN COALESCE(NEW, OLD);
                END IF;
                IF NOT EXISTS (SELECT 1 FROM organisation_members
                               WHERE organisation_id = OLD.organisation_id AND role = 'owner' AND id <> OLD.id) THEN
                    RAISE EXCEPTION 'An organisation must keep at least one owner' USING ERRCODE = 'check_violation';
                END IF;
                RETURN COALESCE(NEW, OLD);
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER organisation_members_owner_guard
                BEFORE UPDATE OR DELETE ON organisation_members
                FOR EACH ROW EXECUTE FUNCTION organisation_members_owner_guard();

            -- At most 3 organisations per person (the service checks first, under a lock on the user).
            CREATE OR REPLACE FUNCTION organisation_members_limit_guard() RETURNS trigger AS $$
            BEGIN
                PERFORM 1 FROM users WHERE id = NEW.user_id FOR UPDATE;
                IF (SELECT count(*) FROM organisation_members WHERE user_id = NEW.user_id) >= 3 THEN
                    RAISE EXCEPTION 'A person can belong to at most 3 organisations' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER organisation_members_limit_guard
                BEFORE INSERT ON organisation_members
                FOR EACH ROW EXECUTE FUNCTION organisation_members_limit_guard();

            -- Organisation logos: a new document purpose, PNG or JPG only.
            ALTER TABLE documents DROP CONSTRAINT documents_check_0;
            ALTER TABLE documents ADD CONSTRAINT documents_check_0 CHECK (purpose IN ('evidence', 'cv', 'organisation_logo'));
            ALTER TABLE documents DROP CONSTRAINT documents_check_2;
            ALTER TABLE documents ADD CONSTRAINT documents_check_2 CHECK (
                (purpose = 'evidence' AND extension IN ('pdf', 'jpg', 'png'))
                OR (purpose = 'cv' AND extension IN ('pdf', 'docx'))
                OR (purpose = 'organisation_logo' AND extension IN ('jpg', 'png')));
            ALTER TABLE documents DROP CONSTRAINT documents_check_3;
            ALTER TABLE documents ADD CONSTRAINT documents_check_3 CHECK (
                (purpose = 'evidence' AND mime_type IN ('application/pdf', 'image/jpeg', 'image/png'))
                OR (purpose = 'cv' AND mime_type IN ('application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'))
                OR (purpose = 'organisation_logo' AND mime_type IN ('image/jpeg', 'image/png')));
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE documents DROP CONSTRAINT documents_check_3;
            ALTER TABLE documents ADD CONSTRAINT documents_check_3 CHECK (
                (purpose = 'evidence' AND mime_type IN ('application/pdf', 'image/jpeg', 'image/png'))
                OR (purpose = 'cv' AND mime_type IN ('application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')));
            ALTER TABLE documents DROP CONSTRAINT documents_check_2;
            ALTER TABLE documents ADD CONSTRAINT documents_check_2 CHECK (
                (purpose = 'evidence' AND extension IN ('pdf', 'jpg', 'png'))
                OR (purpose = 'cv' AND extension IN ('pdf', 'docx')));
            ALTER TABLE documents DROP CONSTRAINT documents_check_0;
            ALTER TABLE documents ADD CONSTRAINT documents_check_0 CHECK (purpose IN ('evidence', 'cv'));
        SQL);
        Schema::dropIfExists('organisation_invitations');
        Schema::dropIfExists('organisation_members');
        Schema::dropIfExists('organisations');
        DB::unprepared('DROP FUNCTION IF EXISTS organisation_members_owner_guard(); DROP FUNCTION IF EXISTS organisation_members_limit_guard();');
    }
};
