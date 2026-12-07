<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3.9.3 (M3_9_PLAN §2C, D-128 J6): interview scheduling for shortlisted applications.
 *  - the organisation proposes a time (Lusaka), a length of 15 to 240 minutes, and in person (place),
 *    video (an https link) or phone (no number stored), with an optional note;
 *  - the applicant accepts or asks for another time with a message; the organisation then proposes
 *    again (the old proposal becomes "replaced") or cancels with a reason;
 *  - one open interview per application; an open interview is cancelled automatically when the
 *    application is decided or withdrawn;
 *  - a proposal is made only for a shortlisted application, in the future, at most 181 days ahead;
 *    its details never change (a new time is a new proposal); statuses move only forward.
 * Interviews go with their application (deleted with it, and when it is anonymised).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('application_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('starts_at');
            $table->smallInteger('duration_minutes');
            $table->string('mode', 20);
            $table->string('location', 200)->nullable();
            $table->string('video_link', 500)->nullable();
            $table->string('note', 1000)->nullable();
            $table->string('status', 20)->default('proposed');
            $table->string('applicant_message', 500)->nullable();
            $table->timestampTz('responded_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->string('cancelled_by', 20)->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index(['application_id', 'created_at']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE interviews
                ADD CONSTRAINT interviews_duration_check CHECK (duration_minutes BETWEEN 15 AND 240),
                ADD CONSTRAINT interviews_mode_check CHECK (
                    (mode = 'in_person' AND location IS NOT NULL AND char_length(btrim(location)) >= 2 AND video_link IS NULL)
                    OR (mode = 'video' AND video_link ~ '^https://[^\s]+$' AND location IS NULL)
                    OR (mode = 'phone' AND location IS NULL AND video_link IS NULL)),
                ADD CONSTRAINT interviews_status_check CHECK (status IN ('proposed', 'accepted', 'change_requested', 'cancelled', 'replaced')),
                ADD CONSTRAINT interviews_answer_check CHECK (
                    (status <> 'change_requested' OR (applicant_message IS NOT NULL AND char_length(btrim(applicant_message)) >= 2))
                    AND ((status IN ('accepted', 'change_requested')) <= (responded_at IS NOT NULL))),
                ADD CONSTRAINT interviews_cancel_check CHECK (
                    (status = 'cancelled') = (cancelled_by IS NOT NULL)
                    AND (cancelled_by IS NULL OR (cancelled_by IN ('organisation', 'automatic') AND cancel_reason IS NOT NULL AND char_length(btrim(cancel_reason)) >= 2))),
                ADD CONSTRAINT interviews_closed_check CHECK ((status IN ('cancelled', 'replaced')) = (closed_at IS NOT NULL));

            CREATE UNIQUE INDEX interviews_one_open ON interviews (application_id)
                WHERE status IN ('proposed', 'accepted', 'change_requested');

            CREATE OR REPLACE FUNCTION interviews_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'proposed' OR NEW.responded_at IS NOT NULL OR NEW.applicant_message IS NOT NULL OR NEW.closed_at IS NOT NULL THEN
                        RAISE EXCEPTION 'An interview starts as a proposal.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.starts_at <= now() OR NEW.starts_at > now() + interval '181 days' THEN
                        RAISE EXCEPTION 'An interview must be in the future and at most 180 days ahead.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NOT EXISTS (SELECT 1 FROM applications WHERE id = NEW.application_id AND status = 'shortlisted' AND anonymised_at IS NULL FOR SHARE) THEN
                        RAISE EXCEPTION 'Interviews are only for shortlisted applications.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                -- The proposal itself never changes (a new time is a new proposal).
                IF (to_jsonb(NEW) - ARRAY['status', 'applicant_message', 'responded_at', 'cancel_reason', 'cancelled_by', 'closed_at', 'updated_at', 'proposed_by'])
                    IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['status', 'applicant_message', 'responded_at', 'cancel_reason', 'cancelled_by', 'closed_at', 'updated_at', 'proposed_by'])
                   OR (NEW.proposed_by IS DISTINCT FROM OLD.proposed_by AND NEW.proposed_by IS NOT NULL) THEN
                    RAISE EXCEPTION 'An interview proposal cannot be changed. Propose a new time instead.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.status <> OLD.status AND NOT (
                    (OLD.status = 'proposed' AND NEW.status IN ('accepted', 'change_requested', 'cancelled', 'replaced'))
                    OR (OLD.status = 'accepted' AND NEW.status IN ('change_requested', 'cancelled', 'replaced'))
                    OR (OLD.status = 'change_requested' AND NEW.status IN ('cancelled', 'replaced'))
                ) THEN
                    RAISE EXCEPTION 'An interview cannot move from % to %.', OLD.status, NEW.status USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status = OLD.status AND (NEW.applicant_message IS DISTINCT FROM OLD.applicant_message OR NEW.responded_at IS DISTINCT FROM OLD.responded_at
                   OR NEW.cancel_reason IS DISTINCT FROM OLD.cancel_reason OR NEW.cancelled_by IS DISTINCT FROM OLD.cancelled_by OR NEW.closed_at IS DISTINCT FROM OLD.closed_at) THEN
                    RAISE EXCEPTION 'An interview answer is recorded once.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER interviews_guard BEFORE INSERT OR UPDATE ON interviews
                FOR EACH ROW EXECUTE FUNCTION interviews_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('interviews');
        DB::unprepared('DROP FUNCTION IF EXISTS interviews_guard();');
    }
};
