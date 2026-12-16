<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M8.6 (M8_6_PLAN.md §4.1, D-243): enrolment, learning and progress.
 *  - learning_enrolments: a learner's place on a course, pinned to the version published when they enrolled (A3).
 *    One active or completed enrolment per learner and course (A2). `source` and `partner_agreement_id` are for
 *    invitations, cohorts and sponsored places (M8.9); only `open` is used now.
 *  - learning_item_completions: the learner's own marks (A4), one per enrolment and item.
 *  - learning_enrolment_events: an append-only history of the learner's steps (A14).
 * Triggers: a new enrolment's version is published and belongs to the course; a completion's item belongs to the
 * pinned version and the enrolment is active; status moves only as design §6.
 * A16 (to be confirmed by the owner): a trainer's account deletion removes their courses (M8.3), and with them the
 * learners' enrolments in those courses; it must never be blocked by them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_enrolments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('course_id')->constrained('learning_courses')->cascadeOnDelete(); // a trainer's deleted account takes its courses (A16)
            $table->foreignUuid('version_id')->constrained('learning_course_versions')->cascadeOnDelete();
            $table->string('source', 12)->default('open');
            $table->foreignUuid('partner_agreement_id')->nullable()->constrained('partner_agreements')->nullOnDelete();
            $table->string('status', 12)->default('active');
            $table->timestampTz('enrolled_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestampTz('access_ends_at')->nullable();
            $table->timestampTz('last_activity_at')->nullable();
            $table->timestampsTz();
            $table->index(['course_id', 'status']);
            $table->index(['user_id', 'status']);
        });
        Schema::create('learning_item_completions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('enrolment_id')->constrained('learning_enrolments')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('learning_items')->cascadeOnDelete();
            $table->timestampTz('completed_at');
            $table->unique(['enrolment_id', 'item_id']);
        });
        Schema::create('learning_enrolment_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('enrolment_id')->constrained('learning_enrolments')->cascadeOnDelete();
            $table->string('event', 16);
            $table->timestampTz('created_at');
            $table->index(['enrolment_id', 'created_at']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_enrolments
                ADD CONSTRAINT learning_enrolments_source_check CHECK (source IN ('open', 'invitation', 'cohort', 'sponsored')),
                ADD CONSTRAINT learning_enrolments_status_check CHECK (status IN ('active', 'completed', 'withdrawn', 'expired')),
                ADD CONSTRAINT learning_enrolments_completed_check CHECK ((status = 'completed') <= (completed_at IS NOT NULL)),
                ADD CONSTRAINT learning_enrolments_withdrawn_check CHECK ((status = 'withdrawn') = (withdrawn_at IS NOT NULL));
            CREATE UNIQUE INDEX learning_enrolments_one_current ON learning_enrolments (user_id, course_id) WHERE status IN ('active', 'completed');
            ALTER TABLE learning_enrolment_events
                ADD CONSTRAINT learning_enrolment_events_event_check CHECK (event IN ('enrolled', 'withdrawn', 'rejoined', 'completed', 'paused', 'resumed', 'access_ending', 'expired'));

            -- A3: a new enrolment takes a published version of its own course. Design §6: the allowed status moves.
            CREATE OR REPLACE FUNCTION learning_enrolments_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'active' OR NOT EXISTS (
                        SELECT 1 FROM learning_course_versions v WHERE v.id = NEW.version_id AND v.course_id = NEW.course_id AND v.status = 'published') THEN
                        RAISE EXCEPTION 'An enrolment starts active, on a published version of its course.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.course_id IS DISTINCT FROM OLD.course_id OR NEW.version_id IS DISTINCT FROM OLD.version_id OR NEW.source IS DISTINCT FROM OLD.source THEN
                    RAISE EXCEPTION 'An enrolment keeps its learner, course, version and source.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status IS DISTINCT FROM OLD.status AND NOT (
                       (OLD.status = 'active' AND NEW.status IN ('completed', 'withdrawn', 'expired'))
                    OR (OLD.status = 'withdrawn' AND NEW.status = 'active')) THEN
                    RAISE EXCEPTION 'An enrolment can''t move from % to %.', OLD.status, NEW.status USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_enrolments_guard BEFORE INSERT OR UPDATE ON learning_enrolments
                FOR EACH ROW EXECUTE FUNCTION learning_enrolments_guard();

            -- A4: a learner marks items of their own pinned version, while the enrolment is active. Removing a mark
            -- (A5) needs an active enrolment too, unless the enrolment itself is being deleted.
            CREATE OR REPLACE FUNCTION learning_completions_guard() RETURNS trigger AS $$
            DECLARE e learning_enrolments%ROWTYPE;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    SELECT * INTO e FROM learning_enrolments WHERE id = OLD.enrolment_id;
                    -- A16: marks go with a deleted enrolment or a deleted course (its items are already gone).
                    IF FOUND AND e.status <> 'active' AND EXISTS (SELECT 1 FROM learning_items WHERE id = OLD.item_id) THEN
                        RAISE EXCEPTION 'Marks stay once a course is finished or left.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN OLD;
                END IF;
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'A completion does not change.' USING ERRCODE = 'check_violation';
                END IF;
                SELECT * INTO e FROM learning_enrolments WHERE id = NEW.enrolment_id;
                IF e.status <> 'active' OR NOT EXISTS (
                    SELECT 1 FROM learning_items i JOIN learning_lessons l ON l.id = i.lesson_id JOIN learning_modules m ON m.id = l.module_id
                    WHERE i.id = NEW.item_id AND m.version_id = e.version_id) THEN
                    RAISE EXCEPTION 'Only items of the enrolled version can be marked, while the enrolment is active.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_completions_guard BEFORE INSERT OR UPDATE OR DELETE ON learning_item_completions
                FOR EACH ROW EXECUTE FUNCTION learning_completions_guard();

            -- A14: the history is append-only; it goes with its enrolment.
            CREATE OR REPLACE FUNCTION learning_enrolment_events_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' AND NOT EXISTS (SELECT 1 FROM learning_enrolments WHERE id = OLD.enrolment_id) THEN
                    RETURN OLD;
                END IF;
                RAISE EXCEPTION 'Learning enrolment history is append-only.' USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_enrolment_events_guard BEFORE UPDATE OR DELETE ON learning_enrolment_events
                FOR EACH ROW EXECUTE FUNCTION learning_enrolment_events_guard();
        SQL);
    }

    public function down(): void
    {
        abort_if(DB::table('learning_enrolments')->exists(), 409, 'Learners are enrolled; this migration cannot be rolled back.');
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS learning_enrolment_events;
            DROP TABLE IF EXISTS learning_item_completions;
            DROP TABLE IF EXISTS learning_enrolments;
            DROP FUNCTION IF EXISTS learning_enrolment_events_guard();
            DROP FUNCTION IF EXISTS learning_completions_guard();
            DROP FUNCTION IF EXISTS learning_enrolments_guard();
        SQL);
    }
};
