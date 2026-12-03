<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3.4 (D-102, M3_PLAN §M3.4): opportunity discovery.
 *  - full-text search over a posting's title, description and skills (PostgreSQL only, no new
 *    service): `skills_text` holds the skill names (kept by the application when skills change)
 *    and `search_vector` is generated from the three, with a GIN index;
 *  - saved_opportunities: a young person's private bookmarks.
 */
return new class extends Migration
{
    /** postings_guard() as created by 900300. */
    private const GUARD_900300 = <<<'SQL'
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
SQL;

    /**
     * The same guard, ignoring the generated `search_vector`: in a BEFORE trigger PostgreSQL has not
     * computed generated columns yet, so NEW.search_vector is NULL and would look like a change.
     */
    private const GUARD_900400 = <<<'SQL'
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
                IF OLD.status IN ('closed', 'archived') AND (to_jsonb(NEW) - ARRAY['status', 'archived_at', 'updated_at', 'created_by', 'search_vector'])
                    IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['status', 'archived_at', 'updated_at', 'created_by', 'search_vector']) THEN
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
SQL;

    public function up(): void
    {
        Schema::table('postings', function (Blueprint $table) {
            $table->text('skills_text')->nullable();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE postings ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
                setweight(to_tsvector('english', coalesce(title, '')), 'A')
                || setweight(to_tsvector('english', coalesce(skills_text, '')), 'B')
                || setweight(to_tsvector('english', coalesce(description, '')), 'C')
            ) STORED;
        SQL);
        DB::unprepared(self::GUARD_900400);
        DB::unprepared(<<<'SQL'
            CREATE INDEX postings_search_vector_index ON postings USING gin (search_vector);
            CREATE INDEX postings_public_index ON postings (status, closes_at) WHERE status IN ('published', 'closed', 'archived');

            -- Existing postings: fill skills_text from their skills (closed ones are frozen, so the
            -- guard is paused for this one backfill only).
            ALTER TABLE postings DISABLE TRIGGER postings_guard;
            UPDATE postings p SET skills_text = s.names
            FROM (
                SELECT ps.posting_id, string_agg(coalesce(sk.name, ps.custom_name), ' ' ORDER BY ps.position) AS names
                FROM posting_skills ps LEFT JOIN skills sk ON sk.id = ps.skill_id
                GROUP BY ps.posting_id
            ) s WHERE s.posting_id = p.id;
            ALTER TABLE postings ENABLE TRIGGER postings_guard;
        SQL);

        Schema::create('saved_opportunities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('posting_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['user_id', 'posting_id']);
        });

        DB::unprepared(<<<'SQL'
            -- Only postings that have been published can be saved.
            CREATE OR REPLACE FUNCTION saved_opportunities_guard() RETURNS trigger AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM postings WHERE id = NEW.posting_id AND published_at IS NOT NULL) THEN
                    RAISE EXCEPTION 'Only a published posting can be saved.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER saved_opportunities_guard BEFORE INSERT ON saved_opportunities
                FOR EACH ROW EXECUTE FUNCTION saved_opportunities_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_opportunities');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS saved_opportunities_guard();
            DROP INDEX IF EXISTS postings_public_index;
            DROP INDEX IF EXISTS postings_search_vector_index;
            ALTER TABLE postings DROP COLUMN IF EXISTS search_vector;
            ALTER TABLE postings DROP COLUMN IF EXISTS skills_text;
        SQL);
        DB::unprepared(self::GUARD_900300);
    }
};
