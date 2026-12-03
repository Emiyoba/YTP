<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3.3 (D-102, M3_PLAN §M3.3): job and internship postings.
 *  - postings: draft, published, closed, archived (removal by moderation arrives in M3.6);
 *  - publishing needs a currently verified organisation, every required field and the
 *    confirmation that applicants are never asked for money (item D3), all checked here too;
 *  - after publication the type is fixed and the closing date can never be moved into the past;
 *    a closed or archived posting's content is frozen;
 *  - posting_skills: catalogue skills or the employer's own wording;
 *  - posting_revisions: an append-only record of changes to the core terms after publication.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('postings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 15)->default('draft');
            $table->string('type', 15);
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->text('responsibilities')->nullable();
            $table->text('requirements')->nullable();
            $table->string('education_level', 30)->nullable();
            $table->string('experience_level', 10)->nullable();
            $table->foreignUuid('province_id')->nullable()->constrained('provinces')->restrictOnDelete();
            $table->string('town', 100)->nullable();
            $table->string('work_arrangement', 10)->nullable();
            $table->string('employment_type', 15)->nullable();
            $table->smallInteger('openings')->nullable();
            $table->date('opens_on')->nullable();
            $table->timestampTz('closes_at')->nullable();
            $table->jsonb('questions')->default('[]');
            $table->integer('pay_min')->nullable();
            $table->integer('pay_max')->nullable();
            $table->string('pay_period', 10)->nullable();
            $table->smallInteger('duration_weeks')->nullable();
            $table->boolean('is_paid')->nullable();
            $table->string('supervisor_role', 150)->nullable();
            $table->text('learning_objectives')->nullable();
            $table->boolean('counts_as_attachment')->nullable();
            $table->timestampTz('no_fees_confirmed_at')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->string('closed_reason', 10)->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->index(['organisation_id', 'status']);
            $table->index(['status', 'closes_at']);
        });

        Schema::create('posting_skills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('posting_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('skill_id')->nullable()->constrained('skills')->restrictOnDelete();
            $table->string('custom_name', 80)->nullable();
            $table->string('custom_key', 80)->nullable();
            $table->smallInteger('position')->default(0);
            $table->timestampsTz();

            $table->index('posting_id');
        });

        Schema::create('posting_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('posting_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('changes');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['posting_id', 'created_at']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE postings
                ADD CONSTRAINT postings_status_check CHECK (status IN ('draft', 'published', 'closed', 'archived')),
                ADD CONSTRAINT postings_type_check CHECK (type IN ('job', 'internship')),
                ADD CONSTRAINT postings_title_check CHECK (char_length(btrim(title)) >= 3),
                ADD CONSTRAINT postings_text_length_check CHECK (
                    (description IS NULL OR char_length(description) <= 8000)
                    AND (responsibilities IS NULL OR char_length(responsibilities) <= 4000)
                    AND (requirements IS NULL OR char_length(requirements) <= 4000)
                    AND (learning_objectives IS NULL OR char_length(learning_objectives) <= 3000)),
                ADD CONSTRAINT postings_education_level_check CHECK (education_level IS NULL OR education_level IN
                    ('secondary', 'certificate', 'diploma', 'advanced_diploma', 'bachelors', 'honours', 'postgraduate_diploma', 'masters', 'doctorate', 'other')),
                ADD CONSTRAINT postings_experience_level_check CHECK (experience_level IS NULL OR experience_level IN ('entry', 'junior', 'mid', 'senior')),
                ADD CONSTRAINT postings_work_arrangement_check CHECK (work_arrangement IS NULL OR work_arrangement IN ('on_site', 'hybrid', 'remote')),
                ADD CONSTRAINT postings_employment_type_check CHECK (employment_type IS NULL OR employment_type IN ('full_time', 'part_time', 'contract', 'temporary')),
                ADD CONSTRAINT postings_openings_check CHECK (openings IS NULL OR openings BETWEEN 1 AND 100),
                ADD CONSTRAINT postings_duration_check CHECK (duration_weeks IS NULL OR duration_weeks BETWEEN 1 AND 104),
                ADD CONSTRAINT postings_pay_check CHECK (
                    (pay_min IS NULL OR pay_min > 0) AND (pay_max IS NULL OR (pay_min IS NOT NULL AND pay_max >= pay_min))
                    AND ((pay_min IS NULL) = (pay_period IS NULL))
                    AND (pay_period IS NULL OR pay_period IN ('hour', 'month', 'year'))),
                ADD CONSTRAINT postings_unpaid_check CHECK (is_paid IS DISTINCT FROM false OR pay_min IS NULL),
                ADD CONSTRAINT postings_questions_check CHECK (jsonb_typeof(questions) = 'array' AND jsonb_array_length(questions) <= 5),
                ADD CONSTRAINT postings_closed_reason_check CHECK (closed_reason IS NULL OR closed_reason IN ('deadline', 'by_hand'));

            ALTER TABLE posting_skills
                ADD CONSTRAINT posting_skills_one_kind_check CHECK ((skill_id IS NULL) <> (custom_name IS NULL)),
                ADD CONSTRAINT posting_skills_custom_check CHECK ((custom_name IS NULL) = (custom_key IS NULL)
                    AND (custom_name IS NULL OR char_length(btrim(custom_name)) >= 2));
            CREATE UNIQUE INDEX posting_skills_skill_unique ON posting_skills (posting_id, skill_id) WHERE skill_id IS NOT NULL;
            CREATE UNIQUE INDEX posting_skills_custom_unique ON posting_skills (posting_id, custom_key) WHERE custom_key IS NOT NULL;

            CREATE OR REPLACE FUNCTION postings_guard() RETURNS trigger AS $$
            DECLARE
                org record;
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'draft' OR NEW.published_at IS NOT NULL THEN
                        RAISE EXCEPTION 'A new posting starts as a draft.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                IF NEW.organisation_id <> OLD.organisation_id OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A posting cannot move to another organisation.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                -- Allowed status changes.
                IF NEW.status <> OLD.status AND NOT (
                    (OLD.status = 'draft' AND NEW.status = 'published')
                    OR (OLD.status = 'published' AND NEW.status = 'closed')
                    OR (OLD.status = 'closed' AND NEW.status = 'archived')
                ) THEN
                    RAISE EXCEPTION 'A posting cannot move from % to %.', OLD.status, NEW.status USING ERRCODE = 'check_violation';
                END IF;

                -- A closed or archived posting's content is frozen.
                IF OLD.status IN ('closed', 'archived') AND (to_jsonb(NEW) - ARRAY['status', 'archived_at', 'updated_at', 'created_by'])
                    IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['status', 'archived_at', 'updated_at', 'created_by']) THEN
                    RAISE EXCEPTION 'A closed posting cannot be changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF OLD.status <> 'draft' AND NEW.type <> OLD.type THEN
                    RAISE EXCEPTION 'The type of a published posting cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.status = 'published' AND NEW.closes_at IS DISTINCT FROM OLD.closes_at AND NEW.closes_at <= now() THEN
                    RAISE EXCEPTION 'The closing date must be in the future.' USING ERRCODE = 'check_violation';
                END IF;

                IF OLD.status = 'draft' AND NEW.status = 'published' THEN
                    SELECT verification_status, verification_expires_at INTO org FROM organisations WHERE id = NEW.organisation_id FOR SHARE;
                    IF org.verification_status <> 'verified' OR org.verification_expires_at <= now() THEN
                        RAISE EXCEPTION 'Only a verified organisation can publish.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.published_at IS NULL OR NEW.no_fees_confirmed_at IS NULL OR NEW.closes_at IS NULL OR NEW.closes_at <= now()
                       OR NEW.description IS NULL OR NEW.responsibilities IS NULL OR NEW.requirements IS NULL
                       OR NEW.experience_level IS NULL OR NEW.work_arrangement IS NULL OR NEW.employment_type IS NULL OR NEW.openings IS NULL
                       OR (NEW.work_arrangement <> 'remote' AND NEW.province_id IS NULL)
                       OR (NEW.type = 'internship' AND (NEW.duration_weeks IS NULL OR NEW.is_paid IS NULL OR NEW.supervisor_role IS NULL
                           OR NEW.learning_objectives IS NULL OR NEW.counts_as_attachment IS NULL
                           OR (NEW.is_paid AND NEW.pay_min IS NULL))) THEN
                        RAISE EXCEPTION 'A posting must be complete to be published.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER postings_guard BEFORE INSERT OR UPDATE ON postings
                FOR EACH ROW EXECUTE FUNCTION postings_guard();

            -- Only drafts are deleted; published postings are closed and archived (the organisation's
            -- own deletion still removes everything).
            CREATE OR REPLACE FUNCTION postings_delete_guard() RETURNS trigger AS $$
            BEGIN
                IF OLD.status <> 'draft' AND EXISTS (SELECT 1 FROM organisations WHERE id = OLD.organisation_id) THEN
                    RAISE EXCEPTION 'Only a draft posting can be deleted.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER postings_delete_guard BEFORE DELETE ON postings
                FOR EACH ROW EXECUTE FUNCTION postings_delete_guard();

            -- The skills of a closed or archived posting are frozen too.
            CREATE OR REPLACE FUNCTION posting_skills_guard() RETURNS trigger AS $$
            DECLARE
                st text;
            BEGIN
                SELECT status INTO st FROM postings WHERE id = COALESCE(NEW.posting_id, OLD.posting_id);
                IF st IN ('closed', 'archived') THEN
                    RAISE EXCEPTION 'A closed posting cannot be changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN COALESCE(NEW, OLD);
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER posting_skills_guard BEFORE INSERT OR UPDATE OR DELETE ON posting_skills
                FOR EACH ROW EXECUTE FUNCTION posting_skills_guard();

            -- Revisions are append-only (a deleted account is cleared; rows go with their posting).
            CREATE OR REPLACE FUNCTION posting_revisions_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.actor_id IS NULL AND (NEW.id, NEW.posting_id, NEW.changes, NEW.created_at)
                       IS NOT DISTINCT FROM (OLD.id, OLD.posting_id, OLD.changes, OLD.created_at) THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'Posting revisions cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF EXISTS (SELECT 1 FROM postings WHERE id = OLD.posting_id) THEN
                    RAISE EXCEPTION 'Posting revisions are kept while the posting exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER posting_revisions_guard BEFORE UPDATE OR DELETE ON posting_revisions
                FOR EACH ROW EXECUTE FUNCTION posting_revisions_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('posting_revisions');
        Schema::dropIfExists('posting_skills');
        DB::unprepared('DROP TRIGGER IF EXISTS postings_delete_guard ON postings;');
        Schema::dropIfExists('postings');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS postings_guard();
            DROP FUNCTION IF EXISTS postings_delete_guard();
            DROP FUNCTION IF EXISTS posting_skills_guard();
            DROP FUNCTION IF EXISTS posting_revisions_guard();
        SQL);
    }
};
