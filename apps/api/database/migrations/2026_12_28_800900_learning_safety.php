<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * M8.10 notices, administration and moderation (M8_10_PLAN §4.1, D-262, N1 to N16).
 *  - learning_reports: what people report (a course, an item or a provider, N6) and why (N7). One open report per
 *    reporter and target. Never deleted; the reporter's link is cleared when their account goes (N15).
 *  - learning_moderation_actions: proportionate actions, each with the reason the provider sees (N8 to N10).
 *    Append-only; the only update clears links to people, providers and organisations that are gone.
 *  - learning_appeals: one per restricting action, decided by a different moderator (N11).
 *  - learning_hidden_items: items of published versions a moderator hid (N8). Published items are frozen, so the
 *    marker lives here; restoring removes the row.
 *  - learning_notice_preferences: email on or off per learning notice group (N2). No row means email is on.
 * Inserts no rows and changes no existing row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('target_type', 10);
            $table->uuid('target_id');
            $table->foreignUuid('course_id')->nullable()->constrained('learning_courses')->nullOnDelete();
            $table->foreignUuid('provider_id')->nullable()->constrained('learning_providers')->nullOnDelete();
            $table->foreignUuid('organisation_id')->nullable()->constrained('organisations')->nullOnDelete();
            $table->string('reason', 14);
            $table->text('details')->nullable();
            $table->string('status', 10)->default('open');
            $table->foreignUuid('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('handled_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
            $table->index(['target_type', 'target_id']);
            $table->index(['reporter_id', 'created_at']);
            $table->index('provider_id');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_reports
                ADD CONSTRAINT learning_reports_target_check CHECK (target_type IN ('course', 'item', 'provider')),
                ADD CONSTRAINT learning_reports_reason_check CHECK (reason IN ('harmful', 'inappropriate', 'misleading', 'spam', 'copyright', 'other')),
                ADD CONSTRAINT learning_reports_status_check CHECK (status IN ('open', 'actioned', 'dismissed')),
                ADD CONSTRAINT learning_reports_details_check CHECK (details IS NULL OR (char_length(details) <= 2000 AND btrim(details) <> '')),
                ADD CONSTRAINT learning_reports_details_needed CHECK (reason NOT IN ('copyright', 'other') OR details IS NOT NULL),
                ADD CONSTRAINT learning_reports_handled_check CHECK ((status = 'open') = (handled_at IS NULL));
            CREATE UNIQUE INDEX learning_reports_open_unique ON learning_reports (reporter_id, target_type, target_id)
                WHERE status = 'open' AND reporter_id IS NOT NULL;

            -- Reports are kept: never deleted (a reporter's account going clears only their link).
            CREATE OR REPLACE FUNCTION learning_reports_guard() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Learning reports are kept.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_reports_guard BEFORE DELETE ON learning_reports
                FOR EACH ROW EXECUTE FUNCTION learning_reports_guard();
        SQL);

        Schema::create('learning_moderation_actions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('target_type', 10);
            $table->uuid('target_id');
            $table->foreignUuid('provider_id')->nullable()->constrained('learning_providers')->nullOnDelete();
            $table->foreignUuid('organisation_id')->nullable()->constrained('organisations')->nullOnDelete();
            $table->string('action', 20);
            $table->text('reason');
            $table->foreignUuid('moderator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('report_id')->nullable()->constrained('learning_reports')->nullOnDelete();
            $table->uuid('reverses_id')->nullable();
            $table->timestampTz('created_at');
            $table->index(['target_type', 'target_id', 'created_at']);
            $table->index(['provider_id', 'created_at']);
            $table->index('created_at');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_moderation_actions ADD CONSTRAINT learning_moderation_actions_reverses_id_foreign
                FOREIGN KEY (reverses_id) REFERENCES learning_moderation_actions (id) ON DELETE SET NULL;
            ALTER TABLE learning_moderation_actions
                ADD CONSTRAINT learning_moderation_actions_target_check CHECK (target_type IN ('course', 'item', 'provider')),
                ADD CONSTRAINT learning_moderation_actions_action_check CHECK (action IN ('warn_provider', 'hide_item', 'restore_item',
                    'unpublish_course', 'republish_course', 'suspend_course', 'reinstate_course', 'suspend_provider', 'reinstate_provider')),
                ADD CONSTRAINT learning_moderation_actions_pair_check CHECK (
                    (target_type = 'item' AND action IN ('hide_item', 'restore_item'))
                    OR (target_type = 'course' AND action IN ('unpublish_course', 'republish_course', 'suspend_course', 'reinstate_course'))
                    OR (target_type = 'provider' AND action IN ('warn_provider', 'suspend_provider', 'reinstate_provider'))),
                ADD CONSTRAINT learning_moderation_actions_reason_check CHECK (char_length(reason) BETWEEN 1 AND 1000 AND btrim(reason) <> '');

            -- Append-only. The one update allowed clears links to rows or people that are gone.
            CREATE OR REPLACE FUNCTION learning_moderation_actions_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF (to_jsonb(NEW) - 'provider_id' - 'organisation_id' - 'moderator_id' - 'report_id' - 'reverses_id')
                         = (to_jsonb(OLD) - 'provider_id' - 'organisation_id' - 'moderator_id' - 'report_id' - 'reverses_id')
                       AND (NEW.provider_id IS NOT DISTINCT FROM OLD.provider_id OR NEW.provider_id IS NULL)
                       AND (NEW.organisation_id IS NOT DISTINCT FROM OLD.organisation_id OR NEW.organisation_id IS NULL)
                       AND (NEW.moderator_id IS NOT DISTINCT FROM OLD.moderator_id OR NEW.moderator_id IS NULL)
                       AND (NEW.report_id IS NOT DISTINCT FROM OLD.report_id OR NEW.report_id IS NULL)
                       AND (NEW.reverses_id IS NOT DISTINCT FROM OLD.reverses_id OR NEW.reverses_id IS NULL) THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'A learning moderation action cannot be changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RAISE EXCEPTION 'Learning moderation actions are kept.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_moderation_actions_guard BEFORE UPDATE OR DELETE ON learning_moderation_actions
                FOR EACH ROW EXECUTE FUNCTION learning_moderation_actions_guard();
        SQL);

        Schema::create('learning_appeals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('action_id')->unique()->constrained('learning_moderation_actions')->restrictOnDelete();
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
            ALTER TABLE learning_appeals
                ADD CONSTRAINT learning_appeals_status_check CHECK (status IN ('pending', 'upheld', 'overturned')),
                ADD CONSTRAINT learning_appeals_message_check CHECK (char_length(message) BETWEEN 1 AND 2000 AND btrim(message) <> ''),
                ADD CONSTRAINT learning_appeals_decided_check CHECK ((status = 'pending') = (decided_at IS NULL)
                    AND (status = 'pending' OR (decision_reason IS NOT NULL AND char_length(decision_reason) BETWEEN 1 AND 1000)));

            -- An appeal is decided once: a decided appeal never changes again (except clearing people who are gone).
            CREATE OR REPLACE FUNCTION learning_appeals_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Learning appeals are kept.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF OLD.status <> 'pending'
                   AND ((to_jsonb(NEW) - 'submitted_by' - 'decided_by' - 'updated_at') <> (to_jsonb(OLD) - 'submitted_by' - 'decided_by' - 'updated_at')
                        OR (NEW.submitted_by IS DISTINCT FROM OLD.submitted_by AND NEW.submitted_by IS NOT NULL)
                        OR (NEW.decided_by IS DISTINCT FROM OLD.decided_by AND NEW.decided_by IS NOT NULL)) THEN
                    RAISE EXCEPTION 'This appeal has already been decided.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_appeals_guard BEFORE UPDATE OR DELETE ON learning_appeals
                FOR EACH ROW EXECUTE FUNCTION learning_appeals_guard();
        SQL);

        Schema::create('learning_hidden_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('item_id')->unique()->constrained('learning_items')->cascadeOnDelete();
            $table->foreignUuid('action_id')->constrained('learning_moderation_actions')->restrictOnDelete();
            $table->string('reason', 1000);
            $table->timestampTz('hidden_at');
        });
        DB::unprepared(<<<'SQL'
            -- N8: only text, file, video and link items of a published (or later) version can be hidden; never a quiz.
            CREATE OR REPLACE FUNCTION learning_hidden_items_guard() RETURNS trigger AS $$
            DECLARE kind text; vstatus text;
            BEGIN
                SELECT i.kind, v.status INTO kind, vstatus FROM learning_items i
                    JOIN learning_lessons l ON l.id = i.lesson_id
                    JOIN learning_modules m ON m.id = l.module_id
                    JOIN learning_course_versions v ON v.id = m.version_id
                    WHERE i.id = NEW.item_id;
                IF kind IS NULL OR kind = 'quiz' THEN
                    RAISE EXCEPTION 'A quiz can''t be hidden on its own; suspend the course instead.' USING ERRCODE = 'check_violation';
                END IF;
                IF vstatus NOT IN ('published', 'superseded', 'unpublished') THEN
                    RAISE EXCEPTION 'Only items of a published version can be hidden.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_hidden_items_guard BEFORE INSERT OR UPDATE ON learning_hidden_items
                FOR EACH ROW EXECUTE FUNCTION learning_hidden_items_guard();
        SQL);

        Schema::create('learning_notice_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('notice_group', 10);
            $table->boolean('email')->default(true);
            $table->timestampTz('updated_at')->nullable();
            $table->unique(['user_id', 'notice_group']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_notice_preferences ADD CONSTRAINT learning_notice_preferences_group_check
                CHECK (notice_group IN ('courses', 'progress', 'cohorts', 'providing'));
        SQL);
    }

    public function down(): void
    {
        abort_if(DB::table('learning_reports')->exists() || DB::table('learning_moderation_actions')->exists(), 409,
            'Learning reports or moderation actions exist; this migration cannot be rolled back.');
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS learning_notice_preferences;
            DROP TABLE IF EXISTS learning_hidden_items;
            DROP TABLE IF EXISTS learning_appeals;
            DROP TABLE IF EXISTS learning_moderation_actions;
            DROP TABLE IF EXISTS learning_reports;
            DROP FUNCTION IF EXISTS learning_hidden_items_guard();
            DROP FUNCTION IF EXISTS learning_appeals_guard();
            DROP FUNCTION IF EXISTS learning_moderation_actions_guard();
            DROP FUNCTION IF EXISTS learning_reports_guard();
        SQL);
    }
};
