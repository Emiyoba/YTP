<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M7.9a "Reports, safeguarding, moderation and appeals" (M7_9_PLAN §4.1, D-199, T2 to T9).
 *  - mentorship_reports: what people report (a mentor profile, mentorship, message, material, session, programme or
 *    announcement), and automatic reports from repeated feedback concerns (M7.9b). One open report per reporter and
 *    target. The reported side never learns who reported (T4).
 *  - mentorship_safeguarding_views: each section of a reported mentorship a safeguarding officer opened (T6).
 *    Append-only. Private notes are not a section and never can be (H30).
 *  - mentorship_moderation_actions: warnings, hiding and restoring profiles, materials and programmes, and
 *    suspending, reinstating or ending mentorships (T7), each with the reason the person sees. Append-only.
 *  - mentorship_appeals: one per restricting action, decided by a different moderator (T8).
 *  - mentorship_materials and mentorship_programmes gain moderation columns; the mentorships end reason gains
 *    `moderation`.
 * Inserts no rows and changes no existing row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentorship_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('automatic')->default(false);
            $table->string('target_type', 16);
            $table->uuid('target_id');
            $table->foreignUuid('subject_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('mentorship_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('programme_id')->nullable()->constrained('mentorship_programmes')->nullOnDelete();
            $table->foreignUuid('organisation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 20);
            $table->text('details')->nullable();
            $table->string('status', 10)->default('open');
            $table->foreignUuid('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('handled_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
            $table->index(['target_type', 'target_id']);
            $table->index(['reporter_id', 'created_at']);
            $table->index('mentorship_id');
            $table->index('subject_id');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_reports
                ADD CONSTRAINT mentorship_reports_target_check CHECK (target_type IN ('mentor_profile', 'mentorship', 'message', 'material', 'session', 'programme', 'announcement')),
                ADD CONSTRAINT mentorship_reports_reason_check CHECK (reason IN ('unsafe', 'harassment', 'inappropriate', 'in_person', 'spam', 'copyright', 'other', 'repeated_concerns')),
                ADD CONSTRAINT mentorship_reports_status_check CHECK (status IN ('open', 'actioned', 'dismissed')),
                ADD CONSTRAINT mentorship_reports_details_check CHECK (details IS NULL OR char_length(details) <= 2000),
                ADD CONSTRAINT mentorship_reports_handled_check CHECK ((status = 'open') = (handled_at IS NULL)),
                ADD CONSTRAINT mentorship_reports_automatic_check CHECK ((automatic AND reporter_id IS NULL AND reason = 'repeated_concerns')
                    OR (NOT automatic AND reason <> 'repeated_concerns'));
            CREATE UNIQUE INDEX mentorship_reports_open_person_unique ON mentorship_reports (reporter_id, target_type, target_id) WHERE status = 'open' AND reporter_id IS NOT NULL;
            CREATE UNIQUE INDEX mentorship_reports_open_automatic_unique ON mentorship_reports (subject_id) WHERE status = 'open' AND automatic;
        SQL);

        Schema::create('mentorship_safeguarding_views', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('report_id')->constrained('mentorship_reports')->cascadeOnDelete();
            $table->foreignUuid('viewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('section', 16);
            $table->timestampTz('viewed_at');
            $table->index(['report_id', 'viewed_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_safeguarding_views ADD CONSTRAINT mentorship_safeguarding_views_section_check
                CHECK (section IN ('messages', 'agreement', 'milestones', 'sessions', 'shared_notes', 'action_items', 'reflections'));
        SQL);

        Schema::create('mentorship_moderation_actions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('target_type', 16);
            $table->uuid('target_id');
            $table->foreignUuid('subject_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('organisation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 22);
            $table->text('reason');
            $table->foreignUuid('moderator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('report_id')->nullable()->constrained('mentorship_reports')->nullOnDelete();
            $table->uuid('reverses_id')->nullable();
            $table->timestampTz('created_at');
            $table->index(['target_type', 'target_id', 'created_at']);
            $table->index(['subject_id', 'created_at']);
            $table->index(['organisation_id', 'created_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_moderation_actions ADD CONSTRAINT mentorship_moderation_actions_reverses_id_foreign
                FOREIGN KEY (reverses_id) REFERENCES mentorship_moderation_actions (id) ON DELETE SET NULL;
            ALTER TABLE mentorship_moderation_actions
                ADD CONSTRAINT mentorship_moderation_actions_target_check CHECK (target_type IN ('person', 'mentor_profile', 'mentorship', 'material', 'programme')),
                ADD CONSTRAINT mentorship_moderation_actions_action_check CHECK (action IN ('warn_person', 'hide_profile', 'restore_profile',
                    'suspend_mentorship', 'reinstate_mentorship', 'end_mentorship', 'hide_material', 'restore_material', 'hide_programme', 'restore_programme')),
                ADD CONSTRAINT mentorship_moderation_actions_reason_check CHECK (char_length(reason) BETWEEN 1 AND 1000 AND btrim(reason) <> '');

            -- Append-only. The one update allowed clears a person who deleted their account; rows are never deleted
            -- while the action is on record (the reversal link is cleared only by its own row going).
            CREATE OR REPLACE FUNCTION mentorship_moderation_actions_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF (to_jsonb(NEW) - 'subject_id' - 'moderator_id' - 'organisation_id' - 'report_id' - 'reverses_id')
                         = (to_jsonb(OLD) - 'subject_id' - 'moderator_id' - 'organisation_id' - 'report_id' - 'reverses_id')
                       AND (NEW.subject_id IS NOT DISTINCT FROM OLD.subject_id OR NEW.subject_id IS NULL)
                       AND (NEW.moderator_id IS NOT DISTINCT FROM OLD.moderator_id OR NEW.moderator_id IS NULL)
                       AND (NEW.organisation_id IS NOT DISTINCT FROM OLD.organisation_id OR NEW.organisation_id IS NULL)
                       AND (NEW.report_id IS NOT DISTINCT FROM OLD.report_id OR NEW.report_id IS NULL)
                       AND (NEW.reverses_id IS NOT DISTINCT FROM OLD.reverses_id OR NEW.reverses_id IS NULL) THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'A mentorship moderation action cannot be changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RAISE EXCEPTION 'Mentorship moderation actions are kept.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_moderation_actions_guard BEFORE UPDATE OR DELETE ON mentorship_moderation_actions
                FOR EACH ROW EXECUTE FUNCTION mentorship_moderation_actions_guard();

            -- Safeguarding access records: append-only; the one update allowed clears a deleted viewer. They go only
            -- with their report.
            CREATE OR REPLACE FUNCTION mentorship_safeguarding_views_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.viewer_id IS NULL AND (to_jsonb(NEW) - 'viewer_id') = (to_jsonb(OLD) - 'viewer_id') THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'A safeguarding access record cannot be changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF EXISTS (SELECT 1 FROM mentorship_reports WHERE id = OLD.report_id) THEN
                    RAISE EXCEPTION 'Safeguarding access records are kept while the report exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_safeguarding_views_guard BEFORE UPDATE OR DELETE ON mentorship_safeguarding_views
                FOR EACH ROW EXECUTE FUNCTION mentorship_safeguarding_views_guard();

            -- Reports are never deleted while their reporter's account exists; they go only by cascade of nothing
            -- (no parent cascades them), so deletion is refused outright.
            CREATE OR REPLACE FUNCTION mentorship_reports_guard() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Mentorship reports are kept.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_reports_guard BEFORE DELETE ON mentorship_reports
                FOR EACH ROW EXECUTE FUNCTION mentorship_reports_guard();
        SQL);

        Schema::create('mentorship_appeals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('action_id')->unique()->constrained('mentorship_moderation_actions')->cascadeOnDelete();
            $table->foreignUuid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('message');
            $table->string('status', 10)->default('pending');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_reason')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_appeals
                ADD CONSTRAINT mentorship_appeals_status_check CHECK (status IN ('pending', 'upheld', 'overturned')),
                ADD CONSTRAINT mentorship_appeals_message_check CHECK (char_length(message) BETWEEN 1 AND 2000 AND btrim(message) <> ''),
                ADD CONSTRAINT mentorship_appeals_decided_check CHECK ((status = 'pending') = (decided_at IS NULL)
                    AND (status = 'pending' OR (decision_reason IS NOT NULL AND char_length(decision_reason) BETWEEN 1 AND 1000)));
        SQL);

        Schema::table('mentorship_materials', function (Blueprint $table) {
            $table->timestampTz('hidden_at')->nullable();
            $table->string('hidden_reason', 1000)->nullable();
        });
        Schema::table('mentorship_programmes', function (Blueprint $table) {
            $table->timestampTz('moderation_hidden_at')->nullable();
            $table->string('moderation_reason', 1000)->nullable();
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_materials ADD CONSTRAINT mentorship_materials_hidden_check CHECK ((hidden_at IS NULL) = (hidden_reason IS NULL));
            ALTER TABLE mentorship_programmes ADD CONSTRAINT mentorship_programmes_moderation_check CHECK ((moderation_hidden_at IS NULL) = (moderation_reason IS NULL));
            ALTER TABLE mentorships DROP CONSTRAINT mentorships_end_reason_check;
            ALTER TABLE mentorships ADD CONSTRAINT mentorships_end_reason_check CHECK (end_reason IS NULL OR end_reason IN
                ('by_mentor', 'by_mentee', 'blocked', 'role_removed', 'account_deleted', 'programme_completed', 'programme_closed',
                 'left_programme', 'removed_from_programme', 'mentor_left_programme', 'moderation'));
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorships DROP CONSTRAINT mentorships_end_reason_check;
            ALTER TABLE mentorships ADD CONSTRAINT mentorships_end_reason_check CHECK (end_reason IS NULL OR end_reason IN
                ('by_mentor', 'by_mentee', 'blocked', 'role_removed', 'account_deleted', 'programme_completed', 'programme_closed',
                 'left_programme', 'removed_from_programme', 'mentor_left_programme'));
            ALTER TABLE mentorship_programmes DROP CONSTRAINT mentorship_programmes_moderation_check;
            ALTER TABLE mentorship_materials DROP CONSTRAINT mentorship_materials_hidden_check;
            DROP TRIGGER IF EXISTS mentorship_reports_guard ON mentorship_reports;
            DROP TRIGGER IF EXISTS mentorship_safeguarding_views_guard ON mentorship_safeguarding_views;
            DROP TRIGGER IF EXISTS mentorship_moderation_actions_guard ON mentorship_moderation_actions;
        SQL);
        Schema::table('mentorship_programmes', fn (Blueprint $table) => $table->dropColumn(['moderation_hidden_at', 'moderation_reason']));
        Schema::table('mentorship_materials', fn (Blueprint $table) => $table->dropColumn(['hidden_at', 'hidden_reason']));
        Schema::dropIfExists('mentorship_appeals');
        Schema::dropIfExists('mentorship_moderation_actions');
        Schema::dropIfExists('mentorship_safeguarding_views');
        Schema::dropIfExists('mentorship_reports');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS mentorship_reports_guard();
            DROP FUNCTION IF EXISTS mentorship_safeguarding_views_guard();
            DROP FUNCTION IF EXISTS mentorship_moderation_actions_guard();
        SQL);
        // Any mentorship ended by moderation must be reconciled before rolling back (the old check refuses it).
    }
};
