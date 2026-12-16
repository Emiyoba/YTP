<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M8.5 (M8_5_PLAN.md §4.1, D-238): the Learning Centre catalogue.
 *  - learning_course_versions.search_vector: a stored generated tsvector (title A; summary and objectives B,
 *    english) with a GIN index (B4, Z8).
 *  - An index for listing published versions, newest first.
 *  - learning_versions_state_guard (800300) ignores search_vector: in a BEFORE trigger PostgreSQL has not computed
 *    generated columns yet, so NEW.search_vector is NULL and would look like a change to a frozen version.
 * No published-version pointer on learning_courses (a departure from M8_1_DESIGN §8): 800300's partial unique index
 * already allows one published version per course. No data changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_course_versions ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
                setweight(to_tsvector('english'::regconfig, coalesce(title, '')), 'A')
                || setweight(to_tsvector('english'::regconfig, coalesce(summary, '')), 'B')
                || setweight(jsonb_to_tsvector('english'::regconfig, objectives, '["string"]'), 'B')
            ) STORED;
            CREATE INDEX learning_course_versions_search ON learning_course_versions USING gin (search_vector);
            CREATE INDEX learning_course_versions_listed ON learning_course_versions (published_at DESC) WHERE status = 'published';
        SQL);
        DB::unprepared($this->guard(", 'search_vector'"));
    }

    public function down(): void
    {
        DB::unprepared($this->guard(''));
        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS learning_course_versions_listed;
            DROP INDEX IF EXISTS learning_course_versions_search;
            ALTER TABLE learning_course_versions DROP COLUMN IF EXISTS search_vector;
        SQL);
    }

    /** The 800300 state guard, with extra columns a frozen version may differ in. */
    private function guard(string $extra): string
    {
        return <<<SQL
            CREATE OR REPLACE FUNCTION learning_versions_state_guard() RETURNS trigger AS \$\$
            DECLARE kept text[] := ARRAY['status', 'submitted_at', 'decided_at', 'published_at', 'updated_at'{$extra}];
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'draft' THEN
                        RAISE EXCEPTION 'A course version starts as a draft.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF TG_OP = 'DELETE' THEN
                    -- A course's versions go with the course (cascade); otherwise only drafts are removed.
                    IF OLD.status <> 'draft' AND EXISTS (SELECT 1 FROM learning_courses WHERE id = OLD.course_id) THEN
                        RAISE EXCEPTION 'Only a draft version can be removed.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN OLD;
                END IF;
                IF NEW.status IS DISTINCT FROM OLD.status AND NOT (
                       (OLD.status IN ('draft', 'changes_requested') AND NEW.status = 'submitted')
                    OR (OLD.status = 'submitted' AND NEW.status IN ('draft', 'in_review'))
                    OR (OLD.status = 'in_review' AND NEW.status IN ('draft', 'submitted', 'changes_requested', 'rejected', 'approved'))
                    OR (OLD.status = 'approved' AND NEW.status = 'published')
                    OR (OLD.status = 'published' AND NEW.status IN ('superseded', 'unpublished'))
                    OR (OLD.status = 'unpublished' AND NEW.status IN ('published', 'superseded'))) THEN
                    RAISE EXCEPTION 'A course version can''t move from % to %.', OLD.status, NEW.status USING ERRCODE = 'check_violation';
                END IF;
                -- Frozen once sent for review: only the status and its timestamps change, and people's links may be
                -- cleared when their accounts are deleted (SET NULL keys).
                IF NEW.created_by IS NULL THEN kept := kept || ARRAY['created_by']; END IF;
                IF NEW.rights_confirmed_by IS NULL THEN kept := kept || ARRAY['rights_confirmed_by']; END IF;
                IF NEW.based_on_version_id IS NULL THEN kept := kept || ARRAY['based_on_version_id']; END IF;
                IF OLD.status NOT IN ('draft', 'changes_requested') AND (to_jsonb(NEW) - kept) IS DISTINCT FROM (to_jsonb(OLD) - kept) THEN
                    RAISE EXCEPTION 'This course version is frozen.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;
        SQL;
    }
};
