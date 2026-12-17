<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M8.7 (M8_7_PLAN.md §4.1, D-248): quizzes.
 *  - learning_items gains the `quiz` kind with a pass mark (K4), an attempt limit (K5) and the final-quiz flag (K11).
 *  - learning_quiz_questions and learning_quiz_options: one answer, several answers, true or false (K1). The right
 *    options (`is_correct`) never reach a learner (R11). They freeze with their version, like every other part.
 *  - learning_quiz_attempts and learning_quiz_answers: every attempt is kept (R11) and can't change once submitted
 *    (K15). One open attempt per learner and quiz.
 *  - learning_item_completions.attempt_id: a quiz is done only by a passed attempt (K6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('pass_mark')->nullable();
            $table->unsignedSmallInteger('max_attempts')->nullable();
            $table->boolean('is_final')->default(false);
        });
        Schema::create('learning_quiz_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('item_id')->constrained('learning_items')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 10);
            $table->string('text', 1000);
            $table->string('explanation', 1000)->nullable();
            $table->uuid('copied_from_id')->nullable();
            $table->timestampsTz();
        });
        Schema::create('learning_quiz_options', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('question_id')->constrained('learning_quiz_questions')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('text', 300);
            $table->boolean('is_correct')->default(false);
            $table->uuid('copied_from_id')->nullable();
            $table->timestampsTz();
        });
        Schema::create('learning_quiz_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('enrolment_id')->constrained('learning_enrolments')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('learning_items')->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt_no');
            $table->string('status', 10)->default('started');
            $table->jsonb('question_order');
            $table->timestampTz('started_at');
            $table->timestampTz('submitted_at')->nullable();
            $table->unsignedSmallInteger('score')->nullable();
            $table->boolean('passed')->nullable();
            $table->unique(['enrolment_id', 'item_id', 'attempt_no']);
            $table->index('item_id');
        });
        Schema::create('learning_quiz_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('attempt_id')->constrained('learning_quiz_attempts')->cascadeOnDelete();
            $table->foreignUuid('question_id')->constrained('learning_quiz_questions')->cascadeOnDelete();
            $table->foreignUuid('option_id')->constrained('learning_quiz_options')->cascadeOnDelete();
            $table->unique(['attempt_id', 'option_id']);
        });
        Schema::table('learning_item_completions', function (Blueprint $table) {
            $table->foreignUuid('attempt_id')->nullable()->constrained('learning_quiz_attempts')->cascadeOnDelete();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_items
                DROP CONSTRAINT learning_items_kind_check,
                ADD CONSTRAINT learning_items_kind_check CHECK (kind IN ('text', 'file', 'video', 'link', 'quiz')),
                DROP CONSTRAINT learning_items_shape_check,
                ADD CONSTRAINT learning_items_shape_check CHECK (
                    (kind = 'text' AND body IS NOT NULL AND char_length(btrim(body)) BETWEEN 1 AND 20000
                        AND document_id IS NULL AND file_mode IS NULL AND url IS NULL AND source_url IS NULL AND video_host_id IS NULL AND summary IS NULL)
                    OR (kind = 'file' AND document_id IS NOT NULL AND file_mode IS NOT NULL
                        AND body IS NULL AND url IS NULL AND source_url IS NULL AND video_host_id IS NULL)
                    OR (kind = 'video' AND url IS NOT NULL AND video_host_id IS NOT NULL AND summary IS NOT NULL AND char_length(btrim(summary)) BETWEEN 20 AND 2000
                        AND body IS NULL AND document_id IS NULL AND file_mode IS NULL)
                    OR (kind = 'link' AND url IS NOT NULL
                        AND body IS NULL AND document_id IS NULL AND file_mode IS NULL AND source_url IS NULL AND video_host_id IS NULL)
                    OR (kind = 'quiz'
                        AND body IS NULL AND document_id IS NULL AND file_mode IS NULL AND url IS NULL AND source_url IS NULL AND video_host_id IS NULL AND summary IS NULL)),
                -- K4, K5, K11: only a quiz has a pass mark and an attempt limit; only a required quiz is final.
                ADD CONSTRAINT learning_items_quiz_check CHECK (
                    (kind = 'quiz') = (pass_mark IS NOT NULL)
                    AND (pass_mark IS NULL OR pass_mark BETWEEN 50 AND 100)
                    AND (max_attempts IS NULL OR (kind = 'quiz' AND max_attempts BETWEEN 1 AND 10))
                    AND (NOT is_final OR (kind = 'quiz' AND required)));

            ALTER TABLE learning_quiz_questions
                ADD CONSTRAINT learning_quiz_questions_kind_check CHECK (kind IN ('one', 'several', 'true_false')),
                ADD CONSTRAINT learning_quiz_questions_text_check CHECK (char_length(btrim(text)) BETWEEN 1 AND 1000),
                ADD CONSTRAINT learning_quiz_questions_explanation_check CHECK (explanation IS NULL OR char_length(btrim(explanation)) BETWEEN 1 AND 1000),
                ADD CONSTRAINT learning_quiz_questions_position_unique UNIQUE (item_id, position) DEFERRABLE INITIALLY DEFERRED;
            ALTER TABLE learning_quiz_options
                ADD CONSTRAINT learning_quiz_options_text_check CHECK (char_length(btrim(text)) BETWEEN 1 AND 300),
                ADD CONSTRAINT learning_quiz_options_position_unique UNIQUE (question_id, position) DEFERRABLE INITIALLY DEFERRED;
            ALTER TABLE learning_quiz_attempts
                ADD CONSTRAINT learning_quiz_attempts_status_check CHECK (status IN ('started', 'submitted')),
                ADD CONSTRAINT learning_quiz_attempts_attempt_no_check CHECK (attempt_no >= 1),
                ADD CONSTRAINT learning_quiz_attempts_marked_check CHECK (
                    (status = 'started' AND submitted_at IS NULL AND score IS NULL AND passed IS NULL)
                    OR (status = 'submitted' AND submitted_at IS NOT NULL AND score BETWEEN 0 AND 100 AND passed IS NOT NULL));
            -- K5: one open attempt per learner and quiz.
            CREATE UNIQUE INDEX learning_quiz_attempts_one_open ON learning_quiz_attempts (enrolment_id, item_id) WHERE status = 'started';
            CREATE INDEX learning_quiz_answers_attempt_question ON learning_quiz_answers (attempt_id, question_id);

            -- The version a quiz part belongs to (NULL once any parent is gone, while a course is being deleted).
            CREATE OR REPLACE FUNCTION learning_item_version(i uuid) RETURNS uuid AS $$
                SELECT m.version_id FROM learning_items it JOIN learning_lessons l ON l.id = it.lesson_id JOIN learning_modules m ON m.id = l.module_id WHERE it.id = i;
            $$ LANGUAGE sql STABLE;

            -- K11: at most one final quiz per version.
            CREATE OR REPLACE FUNCTION learning_items_final_guard() RETURNS trigger AS $$
            DECLARE v uuid;
            BEGIN
                IF NOT NEW.is_final THEN RETURN NEW; END IF;
                SELECT m.version_id INTO v FROM learning_lessons l JOIN learning_modules m ON m.id = l.module_id WHERE l.id = NEW.lesson_id;
                IF EXISTS (SELECT 1 FROM learning_items it JOIN learning_lessons l ON l.id = it.lesson_id JOIN learning_modules m ON m.id = l.module_id
                           WHERE m.version_id = v AND it.is_final AND it.id <> NEW.id) THEN
                    RAISE EXCEPTION 'A course version has at most one final quiz.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_items_final_guard BEFORE INSERT OR UPDATE ON learning_items
                FOR EACH ROW EXECUTE FUNCTION learning_items_final_guard();

            -- Questions belong to quiz items, and questions and options freeze with their version (M8.4).
            CREATE OR REPLACE FUNCTION learning_quiz_parts_frozen_guard() RETURNS trigger AS $$
            DECLARE i uuid; oi uuid; k text;
            BEGIN
                IF TG_TABLE_NAME = 'learning_quiz_questions' THEN
                    IF TG_OP <> 'DELETE' THEN
                        i := NEW.item_id;
                        SELECT kind INTO k FROM learning_items WHERE id = i;
                        IF k IS DISTINCT FROM 'quiz' THEN
                            RAISE EXCEPTION 'Questions belong to quiz items.' USING ERRCODE = 'check_violation';
                        END IF;
                    END IF;
                    IF TG_OP <> 'INSERT' THEN oi := OLD.item_id; END IF;
                ELSE
                    IF TG_OP <> 'DELETE' THEN SELECT item_id INTO i FROM learning_quiz_questions WHERE id = NEW.question_id; END IF;
                    IF TG_OP <> 'INSERT' THEN SELECT item_id INTO oi FROM learning_quiz_questions WHERE id = OLD.question_id; END IF;
                END IF;
                IF (i IS NOT NULL AND NOT learning_version_open(learning_item_version(i)))
                    OR (oi IS NOT NULL AND NOT learning_version_open(learning_item_version(oi))) THEN
                    RAISE EXCEPTION 'This course version is frozen.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_quiz_questions_frozen_guard BEFORE INSERT OR UPDATE OR DELETE ON learning_quiz_questions
                FOR EACH ROW EXECUTE FUNCTION learning_quiz_parts_frozen_guard();
            CREATE TRIGGER learning_quiz_options_frozen_guard BEFORE INSERT OR UPDATE OR DELETE ON learning_quiz_options
                FOR EACH ROW EXECUTE FUNCTION learning_quiz_parts_frozen_guard();

            -- K5, K15: an attempt starts on an active enrolment, for a quiz of its pinned version; once submitted it
            -- never changes; attempts go only with their enrolment or quiz.
            CREATE OR REPLACE FUNCTION learning_quiz_attempts_guard() RETURNS trigger AS $$
            DECLARE e learning_enrolments%ROWTYPE;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF EXISTS (SELECT 1 FROM learning_enrolments WHERE id = OLD.enrolment_id) AND EXISTS (SELECT 1 FROM learning_items WHERE id = OLD.item_id) THEN
                        RAISE EXCEPTION 'Quiz attempts are kept.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN OLD;
                END IF;
                IF TG_OP = 'INSERT' THEN
                    SELECT * INTO e FROM learning_enrolments WHERE id = NEW.enrolment_id;
                    IF NEW.status <> 'started' OR e.status IS DISTINCT FROM 'active' OR NOT EXISTS (
                        SELECT 1 FROM learning_items it WHERE it.id = NEW.item_id AND it.kind = 'quiz' AND learning_item_version(it.id) = e.version_id) THEN
                        RAISE EXCEPTION 'An attempt starts on an active enrolment, for a quiz of the enrolled version.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF OLD.status = 'submitted' OR NEW.enrolment_id IS DISTINCT FROM OLD.enrolment_id OR NEW.item_id IS DISTINCT FROM OLD.item_id
                    OR NEW.attempt_no IS DISTINCT FROM OLD.attempt_no OR NEW.question_order IS DISTINCT FROM OLD.question_order
                    OR NEW.started_at IS DISTINCT FROM OLD.started_at THEN
                    RAISE EXCEPTION 'A submitted quiz attempt does not change.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_quiz_attempts_guard BEFORE INSERT OR UPDATE OR DELETE ON learning_quiz_attempts
                FOR EACH ROW EXECUTE FUNCTION learning_quiz_attempts_guard();

            -- K10, K15: answers change only while their attempt is open, and only with options of the quiz's questions.
            CREATE OR REPLACE FUNCTION learning_quiz_answers_guard() RETURNS trigger AS $$
            DECLARE a learning_quiz_attempts%ROWTYPE;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'An answer does not change; replace it.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    SELECT * INTO a FROM learning_quiz_attempts WHERE id = OLD.attempt_id;
                    IF FOUND AND a.status <> 'started' AND EXISTS (SELECT 1 FROM learning_quiz_options WHERE id = OLD.option_id) THEN
                        RAISE EXCEPTION 'A submitted quiz attempt does not change.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN OLD;
                END IF;
                SELECT * INTO a FROM learning_quiz_attempts WHERE id = NEW.attempt_id;
                IF a.status IS DISTINCT FROM 'started' OR NOT EXISTS (
                    SELECT 1 FROM learning_quiz_options o JOIN learning_quiz_questions q ON q.id = o.question_id
                    WHERE o.id = NEW.option_id AND q.id = NEW.question_id AND q.item_id = a.item_id) THEN
                    RAISE EXCEPTION 'Answers go to an open attempt, with options of its quiz.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_quiz_answers_guard BEFORE INSERT OR UPDATE OR DELETE ON learning_quiz_answers
                FOR EACH ROW EXECUTE FUNCTION learning_quiz_answers_guard();

            -- M8.6 A4 plus K6: a quiz item is done only by a passed attempt of the same enrolment and quiz, and that
            -- mark is never undone; other items are self-marked and carry no attempt.
            CREATE OR REPLACE FUNCTION learning_completions_guard() RETURNS trigger AS $$
            DECLARE e learning_enrolments%ROWTYPE; k text;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    SELECT kind INTO k FROM learning_items WHERE id = OLD.item_id;
                    SELECT * INTO e FROM learning_enrolments WHERE id = OLD.enrolment_id;
                    -- A16: marks go with a deleted enrolment or a deleted course (its items are already gone).
                    IF FOUND AND k IS NOT NULL AND (e.status <> 'active' OR k = 'quiz') THEN
                        RAISE EXCEPTION 'Marks stay once a course is finished or left, and a passed quiz stays passed.' USING ERRCODE = 'check_violation';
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
                SELECT kind INTO k FROM learning_items WHERE id = NEW.item_id;
                IF (k = 'quiz') <> (NEW.attempt_id IS NOT NULL) OR (k = 'quiz' AND NOT EXISTS (
                    SELECT 1 FROM learning_quiz_attempts a WHERE a.id = NEW.attempt_id AND a.enrolment_id = NEW.enrolment_id
                        AND a.item_id = NEW.item_id AND a.status = 'submitted' AND a.passed)) THEN
                    RAISE EXCEPTION 'A quiz is done only by passing it; other items are marked by the learner.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);
    }

    public function down(): void
    {
        abort_if(DB::table('learning_quiz_attempts')->exists() || DB::table('learning_items')->where('kind', 'quiz')->exists(), 409,
            'Quizzes exist; this migration cannot be rolled back.');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION learning_completions_guard() RETURNS trigger AS $$
            DECLARE e learning_enrolments%ROWTYPE;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    SELECT * INTO e FROM learning_enrolments WHERE id = OLD.enrolment_id;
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
            ALTER TABLE learning_item_completions DROP COLUMN IF EXISTS attempt_id;
            DROP TABLE IF EXISTS learning_quiz_answers;
            DROP TABLE IF EXISTS learning_quiz_attempts;
            DROP TABLE IF EXISTS learning_quiz_options;
            DROP TABLE IF EXISTS learning_quiz_questions;
            DROP TRIGGER IF EXISTS learning_items_final_guard ON learning_items;
            DROP FUNCTION IF EXISTS learning_items_final_guard();
            DROP FUNCTION IF EXISTS learning_quiz_parts_frozen_guard();
            DROP FUNCTION IF EXISTS learning_quiz_attempts_guard();
            DROP FUNCTION IF EXISTS learning_quiz_answers_guard();
            DROP FUNCTION IF EXISTS learning_item_version(uuid);
            ALTER TABLE learning_items
                DROP CONSTRAINT learning_items_quiz_check,
                DROP CONSTRAINT learning_items_shape_check,
                ADD CONSTRAINT learning_items_shape_check CHECK (
                    (kind = 'text' AND body IS NOT NULL AND char_length(btrim(body)) BETWEEN 1 AND 20000
                        AND document_id IS NULL AND file_mode IS NULL AND url IS NULL AND source_url IS NULL AND video_host_id IS NULL AND summary IS NULL)
                    OR (kind = 'file' AND document_id IS NOT NULL AND file_mode IS NOT NULL
                        AND body IS NULL AND url IS NULL AND source_url IS NULL AND video_host_id IS NULL)
                    OR (kind = 'video' AND url IS NOT NULL AND video_host_id IS NOT NULL AND summary IS NOT NULL AND char_length(btrim(summary)) BETWEEN 20 AND 2000
                        AND body IS NULL AND document_id IS NULL AND file_mode IS NULL)
                    OR (kind = 'link' AND url IS NOT NULL
                        AND body IS NULL AND document_id IS NULL AND file_mode IS NULL AND source_url IS NULL AND video_host_id IS NULL)),
                DROP CONSTRAINT learning_items_kind_check,
                ADD CONSTRAINT learning_items_kind_check CHECK (kind IN ('text', 'file', 'video', 'link')),
                DROP COLUMN pass_mark,
                DROP COLUMN max_attempts,
                DROP COLUMN is_final;
        SQL);
    }
};
