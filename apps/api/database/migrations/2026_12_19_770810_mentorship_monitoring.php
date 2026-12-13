<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M7.9b "Feedback, check-ins, inactivity, monitoring and settings" (M7_9_PLAN §4.1, D-202, T10 to T16).
 *  - mentorship_feedback: private answers after a completed session and when a mentorship ends (T10). One per
 *    author and session, one end answer per author and mentorship. Append-only; the person written about never
 *    reads them.
 *  - mentorship_checkins: "How is your mentorship going?" for the mentee every 28 days (T12); only YTP staff
 *    with `mentorship.monitor` read answers.
 *  - mentorship_inactivity: per active mentorship, the last activity, the nudge and the flag (T13).
 *  - mentorship_settings: the thresholds (T15), seeded with the defaults (three rows).
 * Changes no existing row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentorship_feedback', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('session_id')->nullable()->constrained('mentorship_sessions')->cascadeOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('about_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_role', 8);
            $table->string('kind', 8);
            $table->unsignedSmallInteger('useful');
            $table->unsignedSmallInteger('respectful');
            $table->unsignedSmallInteger('relevant');
            $table->unsignedSmallInteger('reliable');
            $table->string('objectives_met', 8)->nullable();
            $table->text('comment')->nullable();
            $table->timestampTz('created_at');
            $table->index(['about_id', 'created_at']);
            $table->index('mentorship_id');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_feedback
                ADD CONSTRAINT mentorship_feedback_role_check CHECK (author_role IN ('mentor', 'mentee')),
                ADD CONSTRAINT mentorship_feedback_kind_check CHECK ((kind = 'session' AND session_id IS NOT NULL AND objectives_met IS NULL)
                    OR (kind = 'end' AND session_id IS NULL AND objectives_met IN ('yes', 'partly', 'no'))),
                ADD CONSTRAINT mentorship_feedback_scores_check CHECK (useful BETWEEN 1 AND 5 AND respectful BETWEEN 1 AND 5
                    AND relevant BETWEEN 1 AND 5 AND reliable BETWEEN 1 AND 5),
                ADD CONSTRAINT mentorship_feedback_comment_check CHECK (comment IS NULL OR char_length(comment) <= 1000);
            CREATE UNIQUE INDEX mentorship_feedback_session_unique ON mentorship_feedback (session_id, author_id) WHERE kind = 'session' AND author_id IS NOT NULL;
            CREATE UNIQUE INDEX mentorship_feedback_end_unique ON mentorship_feedback (mentorship_id, author_id) WHERE kind = 'end' AND author_id IS NOT NULL;

            -- Append-only. The one update allowed clears a person who deleted their account; rows go only with
            -- their mentorship or session.
            CREATE OR REPLACE FUNCTION mentorship_feedback_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF (to_jsonb(NEW) - 'author_id' - 'about_id') = (to_jsonb(OLD) - 'author_id' - 'about_id')
                       AND (NEW.author_id IS NOT DISTINCT FROM OLD.author_id OR NEW.author_id IS NULL)
                       AND (NEW.about_id IS NOT DISTINCT FROM OLD.about_id OR NEW.about_id IS NULL) THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'Mentorship feedback cannot be changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF EXISTS (SELECT 1 FROM mentorships WHERE id = OLD.mentorship_id)
                   AND (OLD.session_id IS NULL OR EXISTS (SELECT 1 FROM mentorship_sessions WHERE id = OLD.session_id)) THEN
                    RAISE EXCEPTION 'Mentorship feedback is kept while its mentorship exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_feedback_guard BEFORE UPDATE OR DELETE ON mentorship_feedback
                FOR EACH ROW EXECUTE FUNCTION mentorship_feedback_guard();
        SQL);

        Schema::create('mentorship_checkins', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('mentee_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('due_at');
            $table->string('answer', 8)->nullable();
            $table->string('comment', 500)->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->foreignUuid('followed_up_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('follow_up_note', 500)->nullable();
            $table->timestampTz('followed_up_at')->nullable();
            $table->timestampTz('created_at');
            $table->index(['mentorship_id', 'due_at']);
            $table->index(['answer', 'followed_up_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_checkins
                ADD CONSTRAINT mentorship_checkins_answer_check CHECK (answer IS NULL OR answer IN ('well', 'okay', 'not_well')),
                ADD CONSTRAINT mentorship_checkins_answered_check CHECK ((answer IS NULL) = (answered_at IS NULL)),
                ADD CONSTRAINT mentorship_checkins_closed_check CHECK (answered_at IS NULL OR closed_at IS NULL),
                ADD CONSTRAINT mentorship_checkins_comment_check CHECK (comment IS NULL OR answer IS NOT NULL),
                ADD CONSTRAINT mentorship_checkins_follow_up_check CHECK ((followed_up_at IS NULL) = (follow_up_note IS NULL)
                    AND (followed_up_at IS NULL OR answer = 'not_well'));
            CREATE UNIQUE INDEX mentorship_checkins_open_unique ON mentorship_checkins (mentorship_id) WHERE answered_at IS NULL AND closed_at IS NULL;
        SQL);

        Schema::create('mentorship_inactivity', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentorship_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestampTz('last_activity_at');
            $table->timestampTz('nudged_at')->nullable();
            $table->timestampTz('flagged_at')->nullable();
            $table->string('flagged_to', 10)->nullable();
            $table->timestampTz('cleared_at')->nullable();
            $table->timestampTz('updated_at');
            $table->index('flagged_at');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_inactivity
                ADD CONSTRAINT mentorship_inactivity_flag_check CHECK ((flagged_at IS NULL) = (flagged_to IS NULL)
                    AND (flagged_to IS NULL OR flagged_to IN ('programme', 'ytp')));
        SQL);

        Schema::create('mentorship_settings', function (Blueprint $table) {
            $table->string('key', 16)->primary();
            $table->unsignedSmallInteger('value');
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('updated_at');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_settings
                ADD CONSTRAINT mentorship_settings_key_check CHECK ((key = 'nudge_days' AND value BETWEEN 7 AND 60)
                    OR (key = 'flag_days' AND value BETWEEN 14 AND 120) OR (key = 'checkin_days' AND value BETWEEN 14 AND 90));
            INSERT INTO mentorship_settings (key, value, updated_at) VALUES ('nudge_days', 21, now()), ('flag_days', 45, now()), ('checkin_days', 28, now());
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('mentorship_settings');
        Schema::dropIfExists('mentorship_inactivity');
        Schema::dropIfExists('mentorship_checkins');
        DB::unprepared('DROP TRIGGER IF EXISTS mentorship_feedback_guard ON mentorship_feedback; DROP FUNCTION IF EXISTS mentorship_feedback_guard();');
        Schema::dropIfExists('mentorship_feedback');
    }
};
