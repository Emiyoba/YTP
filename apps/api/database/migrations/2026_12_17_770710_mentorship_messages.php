<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M7.8b "Messages" (M7_8_PLAN §4.1 and §4.4, D-189, Q7 to Q13, Q15).
 *  - mentorship_messages: one conversation per mentorship, between its mentor and mentee only. Text only, 1 to
 *    2,000 characters, server time, no editing. The sender may withdraw a message within 5 minutes; the text is
 *    kept for safeguarding (M7.9). A deleted sender shows as "Deleted account" (SET NULL).
 *  - mentorship_message_reads: when each person last read the conversation (their own unread count only, Q11).
 *  - mentorship_programme_announcements: one-way announcements from a programme's managers to its
 *    participants, its mentors or both (Q13). Nobody replies.
 *  - Append-only guards: a message changes only to be withdrawn once, or to lose a deleted sender; an
 *    announcement changes only to lose a deleted author. Rows go with their mentorship or programme.
 *  - The programme events subject check gains `announcement`.
 * Inserts no rows and changes no existing row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentorship_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestampTz('sent_at')->useCurrent();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->index(['mentorship_id', 'sent_at']);
            $table->index(['sender_id', 'sent_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_messages ADD CONSTRAINT mentorship_messages_body_check
                CHECK (char_length(body) BETWEEN 1 AND 2000 AND btrim(body) <> '');
            ALTER TABLE mentorship_messages ADD CONSTRAINT mentorship_messages_withdraw_check
                CHECK (withdrawn_at IS NULL OR (withdrawn_at >= sent_at AND withdrawn_at <= sent_at + interval '5 minutes'));

            -- Append-only. Allowed updates: setting withdrawn_at once (within 5 minutes of sending, by the
            -- check above), and clearing the sender of a deleted account. Rows go with their mentorship.
            CREATE OR REPLACE FUNCTION mentorship_messages_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF OLD.withdrawn_at IS NULL AND NEW.withdrawn_at IS NOT NULL
                       AND (to_jsonb(NEW) - 'withdrawn_at') = (to_jsonb(OLD) - 'withdrawn_at') THEN
                        RETURN NEW;
                    END IF;
                    IF NEW.sender_id IS NULL AND (to_jsonb(NEW) - 'sender_id') = (to_jsonb(OLD) - 'sender_id') THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'A mentorship message cannot be changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF EXISTS (SELECT 1 FROM mentorships WHERE id = OLD.mentorship_id) THEN
                    RAISE EXCEPTION 'Mentorship messages are kept while the mentorship exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_messages_guard BEFORE UPDATE OR DELETE ON mentorship_messages
                FOR EACH ROW EXECUTE FUNCTION mentorship_messages_guard();

            -- Only the mentorship's mentor or mentee sends a message.
            CREATE OR REPLACE FUNCTION mentorship_messages_sender_guard() RETURNS trigger AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM mentorships WHERE id = NEW.mentorship_id
                               AND NEW.sender_id IS NOT NULL AND NEW.sender_id IN (mentor_id, mentee_id)) THEN
                    RAISE EXCEPTION 'Only the mentor and the mentee write in a mentorship.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_messages_sender_guard BEFORE INSERT ON mentorship_messages
                FOR EACH ROW EXECUTE FUNCTION mentorship_messages_sender_guard();
        SQL);

        Schema::create('mentorship_message_reads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('last_read_at');
            $table->unique(['mentorship_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('mentorship_programme_announcements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained('mentorship_programmes')->cascadeOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('audience', 20);
            $table->text('body');
            $table->timestampTz('posted_at')->useCurrent();
            $table->index(['programme_id', 'posted_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programme_announcements ADD CONSTRAINT mentorship_programme_announcements_audience_check
                CHECK (audience IN ('participants', 'mentors', 'both'));
            ALTER TABLE mentorship_programme_announcements ADD CONSTRAINT mentorship_programme_announcements_body_check
                CHECK (char_length(body) BETWEEN 1 AND 2000 AND btrim(body) <> '');

            -- Append-only. The one update allowed clears the author (a deleted account); rows go with their programme.
            CREATE OR REPLACE FUNCTION mentorship_programme_announcements_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.author_id IS NULL AND (to_jsonb(NEW) - 'author_id') = (to_jsonb(OLD) - 'author_id') THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'A programme announcement cannot be changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF EXISTS (SELECT 1 FROM mentorship_programmes WHERE id = OLD.programme_id) THEN
                    RAISE EXCEPTION 'Programme announcements are kept while the programme exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_programme_announcements_guard BEFORE UPDATE OR DELETE ON mentorship_programme_announcements
                FOR EACH ROW EXECUTE FUNCTION mentorship_programme_announcements_guard();

            ALTER TABLE mentorship_programme_events DROP CONSTRAINT mentorship_programme_events_subject_check;
            ALTER TABLE mentorship_programme_events ADD CONSTRAINT mentorship_programme_events_subject_check
                CHECK (subject IN ('programme', 'application', 'member', 'mentor', 'manager', 'resource', 'session', 'template', 'supporter', 'contribution', 'announcement'));
        SQL);
    }

    public function down(): void
    {
        // The append-only guards refuse deletions while the parent exists; the M7.8b rows go with this part.
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programme_events DISABLE TRIGGER mentorship_programme_events_guard;
            DELETE FROM mentorship_programme_events WHERE subject = 'announcement';
            ALTER TABLE mentorship_programme_events ENABLE TRIGGER mentorship_programme_events_guard;
            ALTER TABLE mentorship_programme_events DROP CONSTRAINT mentorship_programme_events_subject_check;
            ALTER TABLE mentorship_programme_events ADD CONSTRAINT mentorship_programme_events_subject_check
                CHECK (subject IN ('programme', 'application', 'member', 'mentor', 'manager', 'resource', 'session', 'template', 'supporter', 'contribution'));
        SQL);
        Schema::dropIfExists('mentorship_programme_announcements');
        Schema::dropIfExists('mentorship_message_reads');
        Schema::dropIfExists('mentorship_messages');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS mentorship_programme_announcements_guard();
            DROP FUNCTION IF EXISTS mentorship_messages_sender_guard();
            DROP FUNCTION IF EXISTS mentorship_messages_guard();
        SQL);
    }
};
