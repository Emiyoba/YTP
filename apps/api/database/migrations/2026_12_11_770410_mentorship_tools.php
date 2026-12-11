<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M7.5b "Between sessions" (M7_5_PLAN §4.1, §4.5, D-161):
 *  - mentorship_session_agenda_items: both participants add items before and during a session;
 *  - mentorship_shared_notes and mentorship_shared_note_versions: one note per session and author, read by
 *    every participant, editable by its author for 48 hours after it is first saved, each save kept;
 *  - mentorship_private_notes: read by their author only, ever (H30); deleted with the author's account;
 *  - mentorship_action_items: owned by the mentor or the mentee, optional due date;
 *  - mentorship_reflections: written by the mentee, shared with the mentor only when the mentee chooses;
 *  - group sessions use the M7.5a tables; a participant removed after a block gets the response `removed`.
 * No address, location or contact columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentorship_session_agenda_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('mentorship_sessions')->cascadeOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('text', 300);
            $table->boolean('done')->default(false);
            $table->unsignedSmallInteger('position');
            $table->timestampsTz();
            $table->index(['session_id', 'position']);
        });

        Schema::create('mentorship_shared_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('mentorship_sessions')->cascadeOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestampTz('editable_until');
            $table->unsignedSmallInteger('version')->default(1);
            $table->timestampsTz();
            $table->unique(['session_id', 'author_id']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_shared_notes ADD CONSTRAINT mentorship_shared_notes_body_check CHECK (char_length(body) BETWEEN 1 AND 4000);

            -- The note's text can change only until its lock time; clearing the author (account deletion) is always allowed.
            CREATE OR REPLACE FUNCTION mentorship_shared_note_lock() RETURNS trigger AS $$
            BEGIN
                IF (NEW.body IS DISTINCT FROM OLD.body OR NEW.editable_until IS DISTINCT FROM OLD.editable_until) AND now() > OLD.editable_until THEN
                    RAISE EXCEPTION 'A shared note is locked 48 hours after it is first saved.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_shared_notes_lock BEFORE UPDATE ON mentorship_shared_notes
                FOR EACH ROW EXECUTE FUNCTION mentorship_shared_note_lock();
        SQL);

        Schema::create('mentorship_shared_note_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('note_id')->constrained('mentorship_shared_notes')->cascadeOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('version');
            $table->text('body');
            $table->timestampTz('created_at');
            $table->unique(['note_id', 'version']);
        });
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER mentorship_shared_note_versions_guard BEFORE UPDATE OR DELETE ON mentorship_shared_note_versions
                FOR EACH ROW EXECUTE FUNCTION mentorship_history_guard('mentorship_shared_notes', 'note_id');
        SQL);

        Schema::create('mentorship_private_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('author_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('mentorship_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('session_id')->nullable()->constrained('mentorship_sessions')->cascadeOnDelete();
            $table->text('body');
            $table->timestampsTz();
            $table->index(['author_id', 'mentorship_id']);
            $table->index(['author_id', 'session_id']);
        });
        DB::statement('ALTER TABLE mentorship_private_notes ADD CONSTRAINT mentorship_private_notes_target_check CHECK ((mentorship_id IS NULL) <> (session_id IS NULL)),'
            .' ADD CONSTRAINT mentorship_private_notes_body_check CHECK (char_length(body) BETWEEN 1 AND 2000)');

        Schema::create('mentorship_action_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('session_id')->nullable()->constrained('mentorship_sessions')->nullOnDelete();
            $table->string('owner', 8);
            $table->string('title', 200);
            $table->date('due_on')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->foreignUuid('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['mentorship_id', 'done_at']);
        });
        DB::statement("ALTER TABLE mentorship_action_items ADD CONSTRAINT mentorship_action_items_owner_check CHECK (owner IN ('mentor', 'mentee'))");

        Schema::create('mentorship_reflections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentee_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('session_id')->nullable()->constrained('mentorship_sessions')->nullOnDelete();
            $table->text('body');
            $table->boolean('shared')->default(false);
            $table->timestampTz('shared_at')->nullable();
            $table->timestampsTz();
            $table->index(['mentorship_id', 'shared']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_reflections ADD CONSTRAINT mentorship_reflections_body_check CHECK (char_length(body) BETWEEN 1 AND 2000);

            -- Only the mentorship's mentee writes reflections.
            CREATE OR REPLACE FUNCTION mentorship_reflection_author_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.mentee_id IS DISTINCT FROM (SELECT mentee_id FROM mentorships WHERE id = NEW.mentorship_id) THEN
                    RAISE EXCEPTION 'Only the mentee writes reflections.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_reflections_author_guard BEFORE INSERT ON mentorship_reflections
                FOR EACH ROW EXECUTE FUNCTION mentorship_reflection_author_guard();

            ALTER TABLE mentorship_session_participants DROP CONSTRAINT mentorship_session_participants_response_check;
            ALTER TABLE mentorship_session_participants ADD CONSTRAINT mentorship_session_participants_response_check
                CHECK (response IN ('invited', 'accepted', 'declined', 'removed'));
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            UPDATE mentorship_session_participants SET response = 'declined' WHERE response = 'removed';
            ALTER TABLE mentorship_session_participants DROP CONSTRAINT mentorship_session_participants_response_check;
            ALTER TABLE mentorship_session_participants ADD CONSTRAINT mentorship_session_participants_response_check
                CHECK (response IN ('invited', 'accepted', 'declined'));
        SQL);
        Schema::dropIfExists('mentorship_reflections');
        Schema::dropIfExists('mentorship_action_items');
        Schema::dropIfExists('mentorship_private_notes');
        Schema::dropIfExists('mentorship_shared_note_versions');
        Schema::dropIfExists('mentorship_shared_notes');
        Schema::dropIfExists('mentorship_session_agenda_items');
        DB::unprepared('DROP FUNCTION IF EXISTS mentorship_shared_note_lock(); DROP FUNCTION IF EXISTS mentorship_reflection_author_guard();');
    }
};
