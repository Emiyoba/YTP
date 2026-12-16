<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M8.4 review, publishing and versions (M8_4_PLAN §4.1, D-233): version timestamps and lineage, one published version
 * per course, version authors (V6), reviews (V7 to V9), version events, and the database rules that freeze a
 * version once it is sent for review, allow only the design §6 moves and keep reviewers away from their own courses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_course_versions', function (Blueprint $table) {
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->foreignUuid('based_on_version_id')->nullable()->constrained('learning_course_versions')->nullOnDelete();
        });
        // V14: the part each copied part came from, so "What changed" can match them.
        foreach (['learning_modules', 'learning_lessons', 'learning_items'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->uuid('copied_from_id')->nullable());
        }

        Schema::create('learning_version_authors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('version_id')->constrained('learning_course_versions')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('first_at');
            $table->unique(['version_id', 'user_id']);
        });

        Schema::create('learning_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('version_id')->constrained('learning_course_versions')->cascadeOnDelete();
            $table->foreignUuid('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('claimed_at');
            $table->string('decision', 20)->nullable();
            $table->text('message')->nullable();
            $table->jsonb('checklist')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index(['version_id', 'claimed_at']);
        });

        Schema::create('learning_version_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('version_id')->constrained('learning_course_versions')->cascadeOnDelete();
            $table->string('event', 30);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 60)->nullable();
            $table->foreignUuid('review_id')->nullable()->constrained('learning_reviews')->cascadeOnDelete();
            $table->timestampTz('created_at');
            $table->index(['version_id', 'created_at']);
        });

        // Existing versions: their creators are their first authors (V6).
        DB::statement(<<<'SQL'
            INSERT INTO learning_version_authors (id, version_id, user_id, first_at)
            SELECT gen_random_uuid(), id, created_by, created_at FROM learning_course_versions WHERE created_by IS NOT NULL
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX learning_course_versions_one_published ON learning_course_versions (course_id) WHERE status = 'published';
            ALTER TABLE learning_reviews
                ADD CONSTRAINT learning_reviews_decision_check CHECK (decision IS NULL OR decision IN
                    ('approved', 'changes_requested', 'rejected', 'released', 'withdrawn', 'taken_over', 'provider_withdrawn')),
                ADD CONSTRAINT learning_reviews_decided_check CHECK ((decision IS NULL) = (decided_at IS NULL)),
                ADD CONSTRAINT learning_reviews_message_check CHECK (message IS NULL OR char_length(btrim(message)) BETWEEN 1 AND 2000),
                ADD CONSTRAINT learning_reviews_reason_needed CHECK (decision NOT IN ('changes_requested', 'rejected') OR char_length(btrim(message)) >= 20);
            CREATE UNIQUE INDEX learning_reviews_one_open ON learning_reviews (version_id) WHERE decided_at IS NULL;

            -- Version events are history: never changed or removed (except with their version).
            CREATE OR REPLACE FUNCTION learning_version_events_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.actor_id IS NULL AND (to_jsonb(NEW) - 'actor_id') = (to_jsonb(OLD) - 'actor_id') THEN
                    RETURN NEW; -- the actor's account was deleted
                END IF;
                IF TG_OP = 'DELETE' AND NOT EXISTS (SELECT 1 FROM learning_course_versions WHERE id = OLD.version_id) THEN
                    RETURN OLD;
                END IF;
                RAISE EXCEPTION 'Learning version events are append-only.' USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_version_events_guard BEFORE UPDATE OR DELETE ON learning_version_events
                FOR EACH ROW EXECUTE FUNCTION learning_version_events_guard();

            -- Design §6: the only status moves a version may make. New versions start as drafts.
            CREATE OR REPLACE FUNCTION learning_versions_state_guard() RETURNS trigger AS $$
            DECLARE kept text[] := ARRAY['status', 'submitted_at', 'decided_at', 'published_at', 'updated_at'];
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
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_versions_state_guard BEFORE INSERT OR UPDATE OR DELETE ON learning_course_versions
                FOR EACH ROW EXECUTE FUNCTION learning_versions_state_guard();

            -- The structure of a frozen version can't change. Parts whose version is already gone are being removed
            -- with their course (cascade) and pass.
            CREATE OR REPLACE FUNCTION learning_version_open(v uuid) RETURNS boolean AS $$
                SELECT COALESCE((SELECT status IN ('draft', 'changes_requested') FROM learning_course_versions WHERE id = v), true);
            $$ LANGUAGE sql STABLE;
            CREATE OR REPLACE FUNCTION learning_parts_frozen_guard() RETURNS trigger AS $$
            DECLARE v uuid; ov uuid;
            BEGIN
                IF TG_TABLE_NAME = 'learning_modules' THEN
                    IF TG_OP <> 'DELETE' THEN v := NEW.version_id; END IF;
                    IF TG_OP <> 'INSERT' THEN ov := OLD.version_id; END IF;
                ELSIF TG_TABLE_NAME = 'learning_lessons' THEN
                    IF TG_OP <> 'DELETE' THEN SELECT version_id INTO v FROM learning_modules WHERE id = NEW.module_id; END IF;
                    IF TG_OP <> 'INSERT' THEN SELECT version_id INTO ov FROM learning_modules WHERE id = OLD.module_id; END IF;
                ELSE
                    IF TG_OP <> 'DELETE' THEN SELECT m.version_id INTO v FROM learning_lessons l JOIN learning_modules m ON m.id = l.module_id WHERE l.id = NEW.lesson_id; END IF;
                    IF TG_OP <> 'INSERT' THEN SELECT m.version_id INTO ov FROM learning_lessons l JOIN learning_modules m ON m.id = l.module_id WHERE l.id = OLD.lesson_id; END IF;
                END IF;
                IF (v IS NOT NULL AND NOT learning_version_open(v)) OR (ov IS NOT NULL AND NOT learning_version_open(ov)) THEN
                    RAISE EXCEPTION 'This course version is frozen.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_modules_frozen_guard BEFORE INSERT OR UPDATE OR DELETE ON learning_modules
                FOR EACH ROW EXECUTE FUNCTION learning_parts_frozen_guard();
            CREATE TRIGGER learning_lessons_frozen_guard BEFORE INSERT OR UPDATE OR DELETE ON learning_lessons
                FOR EACH ROW EXECUTE FUNCTION learning_parts_frozen_guard();
            CREATE TRIGGER learning_items_frozen_guard BEFORE INSERT OR UPDATE OR DELETE ON learning_items
                FOR EACH ROW EXECUTE FUNCTION learning_parts_frozen_guard();

            -- V6: nobody reviews their own trainer course, a course of an organisation they belong to, or a course
            -- they wrote any version of.
            CREATE OR REPLACE FUNCTION learning_reviews_conflict_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.reviewer_id IS NULL OR (TG_OP = 'UPDATE' AND NEW.reviewer_id IS NOT DISTINCT FROM OLD.reviewer_id AND NEW.decision IS NOT DISTINCT FROM OLD.decision) THEN
                    RETURN NEW;
                END IF;
                IF EXISTS (
                    SELECT 1 FROM learning_course_versions v
                    JOIN learning_courses c ON c.id = v.course_id
                    JOIN learning_providers p ON p.id = c.provider_id
                    WHERE v.id = NEW.version_id AND (
                        p.user_id = NEW.reviewer_id
                        OR EXISTS (SELECT 1 FROM organisation_members om WHERE om.organisation_id = p.organisation_id AND om.user_id = NEW.reviewer_id)
                        OR EXISTS (SELECT 1 FROM learning_version_authors a JOIN learning_course_versions v2 ON v2.id = a.version_id
                                   WHERE v2.course_id = c.id AND a.user_id = NEW.reviewer_id))) THEN
                    RAISE EXCEPTION 'A reviewer can''t review their own organisation''s course or a course they wrote.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_reviews_conflict_guard BEFORE INSERT OR UPDATE ON learning_reviews
                FOR EACH ROW EXECUTE FUNCTION learning_reviews_conflict_guard();
        SQL);
    }

    public function down(): void
    {
        if (DB::table('learning_course_versions')->where('status', '<>', 'draft')->exists() || DB::table('learning_reviews')->exists()) {
            throw new RuntimeException('Reviewed or submitted course versions exist; 800300 cannot be rolled back while they do.');
        }
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS learning_modules_frozen_guard ON learning_modules;
            DROP TRIGGER IF EXISTS learning_lessons_frozen_guard ON learning_lessons;
            DROP TRIGGER IF EXISTS learning_items_frozen_guard ON learning_items;
            DROP TRIGGER IF EXISTS learning_versions_state_guard ON learning_course_versions;
            DROP FUNCTION IF EXISTS learning_parts_frozen_guard();
            DROP FUNCTION IF EXISTS learning_version_open(uuid);
            DROP FUNCTION IF EXISTS learning_versions_state_guard();
            DROP INDEX IF EXISTS learning_course_versions_one_published;
        SQL);
        Schema::dropIfExists('learning_version_events');
        DB::unprepared('DROP FUNCTION IF EXISTS learning_version_events_guard()');
        Schema::dropIfExists('learning_reviews');
        DB::unprepared('DROP FUNCTION IF EXISTS learning_reviews_conflict_guard()');
        Schema::dropIfExists('learning_version_authors');
        foreach (['learning_modules', 'learning_lessons', 'learning_items'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('copied_from_id'));
        }
        Schema::table('learning_course_versions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('based_on_version_id');
            $table->dropColumn(['submitted_at', 'decided_at', 'published_at']);
        });
    }
};
