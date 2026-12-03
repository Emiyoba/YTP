<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3.6 (D-102, M3_PLAN §M3.6): reporting and moderation of opportunities.
 *  - postings.moderation_status: visible, hidden (reversible) or removed;
 *  - organisations.suspended_at: suspension, kept separate from verification (the verification
 *    history is untouched and lifting restores the previous state);
 *  - opportunity_reports: reports by signed-in users (anonymous to the organisation) and automatic
 *    flags; one open report per person and target;
 *  - opportunity_moderation_actions: every action with its reason (append-only);
 *  - opportunity_appeals: one per action, decided by a different person from the moderator;
 *  - hidden or removed postings and suspended organisations take no applications; a suspended
 *    organisation cannot publish.
 */
return new class extends Migration
{
    /** postings_guard() as replaced by 900400. */
    private const GUARD_900400 = <<<'SQL'
            CREATE OR REPLACE FUNCTION postings_guard() RETURNS trigger AS $$
            DECLARE
                org record;
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'draft' OR NEW.published_at IS NOT NULL THEN
                        RAISE EXCEPTION 'A new posting starts as a draft.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                IF NEW.organisation_id <> OLD.organisation_id OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A posting cannot move to another organisation.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                -- Allowed status changes.
                IF NEW.status <> OLD.status AND NOT (
                    (OLD.status = 'draft' AND NEW.status = 'published')
                    OR (OLD.status = 'published' AND NEW.status = 'closed')
                    OR (OLD.status = 'closed' AND NEW.status = 'archived')
                ) THEN
                    RAISE EXCEPTION 'A posting cannot move from % to %.', OLD.status, NEW.status USING ERRCODE = 'check_violation';
                END IF;

                -- A closed or archived posting's content is frozen.
                IF OLD.status IN ('closed', 'archived') AND (to_jsonb(NEW) - ARRAY['status', 'archived_at', 'updated_at', 'created_by', 'search_vector'])
                    IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['status', 'archived_at', 'updated_at', 'created_by', 'search_vector']) THEN
                    RAISE EXCEPTION 'A closed posting cannot be changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF OLD.status <> 'draft' AND NEW.type <> OLD.type THEN
                    RAISE EXCEPTION 'The type of a published posting cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.status = 'published' AND NEW.closes_at IS DISTINCT FROM OLD.closes_at AND NEW.closes_at <= now() THEN
                    RAISE EXCEPTION 'The closing date must be in the future.' USING ERRCODE = 'check_violation';
                END IF;

                IF OLD.status = 'draft' AND NEW.status = 'published' THEN
                    SELECT verification_status, verification_expires_at INTO org FROM organisations WHERE id = NEW.organisation_id FOR SHARE;
                    IF org.verification_status <> 'verified' OR org.verification_expires_at <= now() THEN
                        RAISE EXCEPTION 'Only a verified organisation can publish.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.published_at IS NULL OR NEW.no_fees_confirmed_at IS NULL OR NEW.closes_at IS NULL OR NEW.closes_at <= now()
                       OR NEW.description IS NULL OR NEW.responsibilities IS NULL OR NEW.requirements IS NULL
                       OR NEW.experience_level IS NULL OR NEW.work_arrangement IS NULL OR NEW.employment_type IS NULL OR NEW.openings IS NULL
                       OR (NEW.work_arrangement <> 'remote' AND NEW.province_id IS NULL)
                       OR (NEW.type = 'internship' AND (NEW.duration_weeks IS NULL OR NEW.is_paid IS NULL OR NEW.supervisor_role IS NULL
                           OR NEW.learning_objectives IS NULL OR NEW.counts_as_attachment IS NULL
                           OR (NEW.is_paid AND NEW.pay_min IS NULL))) THEN
                        RAISE EXCEPTION 'A posting must be complete to be published.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
SQL;

    /** The same guard, letting moderation hide or remove a closed posting (only moderation_status changes). */
    private const GUARD_900600 = <<<'SQL'
            CREATE OR REPLACE FUNCTION postings_guard() RETURNS trigger AS $$
            DECLARE
                org record;
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'draft' OR NEW.published_at IS NOT NULL THEN
                        RAISE EXCEPTION 'A new posting starts as a draft.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                IF NEW.organisation_id <> OLD.organisation_id OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A posting cannot move to another organisation.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                -- Allowed status changes.
                IF NEW.status <> OLD.status AND NOT (
                    (OLD.status = 'draft' AND NEW.status = 'published')
                    OR (OLD.status = 'published' AND NEW.status = 'closed')
                    OR (OLD.status = 'closed' AND NEW.status = 'archived')
                ) THEN
                    RAISE EXCEPTION 'A posting cannot move from % to %.', OLD.status, NEW.status USING ERRCODE = 'check_violation';
                END IF;

                -- A closed or archived posting's content is frozen.
                IF OLD.status IN ('closed', 'archived') AND (to_jsonb(NEW) - ARRAY['status', 'archived_at', 'updated_at', 'created_by', 'search_vector', 'moderation_status'])
                    IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['status', 'archived_at', 'updated_at', 'created_by', 'search_vector', 'moderation_status']) THEN
                    RAISE EXCEPTION 'A closed posting cannot be changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF OLD.status <> 'draft' AND NEW.type <> OLD.type THEN
                    RAISE EXCEPTION 'The type of a published posting cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.status = 'published' AND NEW.closes_at IS DISTINCT FROM OLD.closes_at AND NEW.closes_at <= now() THEN
                    RAISE EXCEPTION 'The closing date must be in the future.' USING ERRCODE = 'check_violation';
                END IF;

                IF OLD.status = 'draft' AND NEW.status = 'published' THEN
                    SELECT verification_status, verification_expires_at INTO org FROM organisations WHERE id = NEW.organisation_id FOR SHARE;
                    IF org.verification_status <> 'verified' OR org.verification_expires_at <= now() THEN
                        RAISE EXCEPTION 'Only a verified organisation can publish.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.published_at IS NULL OR NEW.no_fees_confirmed_at IS NULL OR NEW.closes_at IS NULL OR NEW.closes_at <= now()
                       OR NEW.description IS NULL OR NEW.responsibilities IS NULL OR NEW.requirements IS NULL
                       OR NEW.experience_level IS NULL OR NEW.work_arrangement IS NULL OR NEW.employment_type IS NULL OR NEW.openings IS NULL
                       OR (NEW.work_arrangement <> 'remote' AND NEW.province_id IS NULL)
                       OR (NEW.type = 'internship' AND (NEW.duration_weeks IS NULL OR NEW.is_paid IS NULL OR NEW.supervisor_role IS NULL
                           OR NEW.learning_objectives IS NULL OR NEW.counts_as_attachment IS NULL
                           OR (NEW.is_paid AND NEW.pay_min IS NULL))) THEN
                        RAISE EXCEPTION 'A posting must be complete to be published.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
SQL;

    public function up(): void
    {
        Schema::table('postings', function (Blueprint $table) {
            $table->string('moderation_status', 10)->default('visible');
        });
        Schema::table('organisations', function (Blueprint $table) {
            $table->timestampTz('suspended_at')->nullable();
        });
        DB::unprepared(self::GUARD_900600);

        Schema::create('opportunity_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('automatic')->default(false);
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('posting_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('reason', 20);
            $table->text('details')->nullable();
            $table->string('status', 10)->default('open');
            $table->foreignUuid('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('handled_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
            $table->index('organisation_id');
        });

        Schema::create('opportunity_moderation_actions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('posting_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->text('reason');
            $table->foreignUuid('moderator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('reverses_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['organisation_id', 'created_at']);
        });
        Schema::table('opportunity_moderation_actions', function (Blueprint $table) {
            $table->foreign('reverses_id')->references('id')->on('opportunity_moderation_actions')->cascadeOnDelete();
        });

        Schema::create('opportunity_appeals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('action_id')->unique()->constrained('opportunity_moderation_actions')->cascadeOnDelete();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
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
            ALTER TABLE postings
                ADD CONSTRAINT postings_moderation_status_check CHECK (moderation_status IN ('visible', 'hidden', 'removed'));

            ALTER TABLE opportunity_reports
                ADD CONSTRAINT opportunity_reports_reason_check CHECK (reason IN ('fraud', 'misleading', 'discriminatory', 'unpaid_as_paid', 'asks_for_money', 'contact_in_title', 'other')),
                ADD CONSTRAINT opportunity_reports_status_check CHECK (status IN ('open', 'actioned', 'dismissed')),
                ADD CONSTRAINT opportunity_reports_details_check CHECK (details IS NULL OR char_length(details) <= 1000),
                ADD CONSTRAINT opportunity_reports_reporter_check CHECK (automatic OR reporter_id IS NOT NULL OR status <> 'open'),
                ADD CONSTRAINT opportunity_reports_handled_check CHECK ((status = 'open') = (handled_at IS NULL));
            -- One open report per person and target (a repeat adds nothing); one open automatic flag per posting.
            CREATE UNIQUE INDEX opportunity_reports_open_person_unique ON opportunity_reports
                (reporter_id, organisation_id, COALESCE(posting_id, '00000000-0000-0000-0000-000000000000'::uuid)) WHERE status = 'open' AND reporter_id IS NOT NULL;
            CREATE UNIQUE INDEX opportunity_reports_open_automatic_unique ON opportunity_reports (posting_id, reason)
                WHERE status = 'open' AND automatic;

            ALTER TABLE opportunity_moderation_actions
                ADD CONSTRAINT opportunity_moderation_actions_action_check CHECK (action IN
                    ('hide_posting', 'remove_posting', 'restore_posting', 'suspend_organisation', 'lift_suspension')),
                ADD CONSTRAINT opportunity_moderation_actions_reason_check CHECK (char_length(btrim(reason)) >= 3 AND char_length(reason) <= 2000),
                ADD CONSTRAINT opportunity_moderation_actions_posting_check CHECK ((action IN ('suspend_organisation', 'lift_suspension')) = (posting_id IS NULL));

            ALTER TABLE opportunity_appeals
                ADD CONSTRAINT opportunity_appeals_status_check CHECK (status IN ('pending', 'upheld', 'overturned')),
                ADD CONSTRAINT opportunity_appeals_message_check CHECK (char_length(btrim(message)) >= 3 AND char_length(message) <= 2000),
                ADD CONSTRAINT opportunity_appeals_decided_check CHECK ((status = 'pending') = (decided_at IS NULL)
                    AND (status = 'pending' OR (decision_reason IS NOT NULL AND char_length(btrim(decision_reason)) >= 3)));

            -- Actions are append-only (a deleted account is cleared to empty; rows go with the organisation).
            CREATE OR REPLACE FUNCTION opportunity_moderation_actions_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.moderator_id IS NULL AND (to_jsonb(NEW) - 'moderator_id') = (to_jsonb(OLD) - 'moderator_id') THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'Moderation actions cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF EXISTS (SELECT 1 FROM organisations WHERE id = OLD.organisation_id) THEN
                    RAISE EXCEPTION 'Moderation actions are kept while the organisation exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER opportunity_moderation_actions_guard BEFORE UPDATE OR DELETE ON opportunity_moderation_actions
                FOR EACH ROW EXECUTE FUNCTION opportunity_moderation_actions_guard();

            -- An appeal is decided once, by someone other than the moderator who took the action.
            CREATE OR REPLACE FUNCTION opportunity_appeals_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND OLD.status <> 'pending' AND (NEW.status <> OLD.status
                   OR NEW.decision_reason IS DISTINCT FROM OLD.decision_reason OR NEW.decided_at IS DISTINCT FROM OLD.decided_at) THEN
                    RAISE EXCEPTION 'A decided appeal cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF TG_OP = 'UPDATE' AND (NEW.message <> OLD.message OR NEW.action_id <> OLD.action_id) THEN
                    RAISE EXCEPTION 'An appeal cannot be edited.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.status <> 'pending' AND OLD.status = 'pending' AND (NEW.decided_by IS NULL OR EXISTS (
                    SELECT 1 FROM opportunity_moderation_actions a WHERE a.id = NEW.action_id AND a.moderator_id = NEW.decided_by)) THEN
                    RAISE EXCEPTION 'An appeal is decided by someone other than the moderator who took the action.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER opportunity_appeals_guard BEFORE UPDATE ON opportunity_appeals
                FOR EACH ROW EXECUTE FUNCTION opportunity_appeals_guard();

            -- No applications to a hidden or removed posting, or to a suspended organisation.
            CREATE OR REPLACE FUNCTION applications_moderation_guard() RETURNS trigger AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM postings p JOIN organisations o ON o.id = p.organisation_id
                           WHERE p.id = NEW.posting_id AND (p.moderation_status <> 'visible' OR o.suspended_at IS NOT NULL)) THEN
                    RAISE EXCEPTION 'This opportunity is not accepting applications.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER applications_moderation_guard BEFORE INSERT ON applications
                FOR EACH ROW EXECUTE FUNCTION applications_moderation_guard();

            -- A suspended organisation cannot publish; a removed posting is never published again.
            CREATE OR REPLACE FUNCTION postings_moderation_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.status = 'published' AND OLD.status = 'draft'
                   AND EXISTS (SELECT 1 FROM organisations WHERE id = NEW.organisation_id AND suspended_at IS NOT NULL) THEN
                    RAISE EXCEPTION 'A suspended organisation cannot publish.' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.moderation_status = 'removed' AND NEW.moderation_status <> 'removed'
                   AND current_setting('ytp.moderation_reverse', true) IS DISTINCT FROM 'on' THEN
                    RAISE EXCEPTION 'A removed posting is restored only by an appeal decision.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER postings_moderation_guard BEFORE UPDATE ON postings
                FOR EACH ROW EXECUTE FUNCTION postings_moderation_guard();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS applications_moderation_guard ON applications;
            DROP TRIGGER IF EXISTS postings_moderation_guard ON postings;
        SQL);
        Schema::dropIfExists('opportunity_appeals');
        Schema::dropIfExists('opportunity_moderation_actions');
        Schema::dropIfExists('opportunity_reports');
        DB::unprepared(self::GUARD_900400);
        Schema::table('organisations', fn (Blueprint $t) => $t->dropColumn('suspended_at'));
        Schema::table('postings', fn (Blueprint $t) => $t->dropColumn('moderation_status'));
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS applications_moderation_guard();
            DROP FUNCTION IF EXISTS postings_moderation_guard();
            DROP FUNCTION IF EXISTS opportunity_moderation_actions_guard();
            DROP FUNCTION IF EXISTS opportunity_appeals_guard();
        SQL);
    }
};
