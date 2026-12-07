<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3.9.2 (M3_9_PLAN §2B, D-128 J5): reopening a posting closed early.
 *  - postings.reopened_at and reopen_count (0 or 1);
 *  - postings_guard() also allows exactly one move from closed back to published: only a posting
 *    closed early by hand, within 30 days of closing, once, still visible (not hidden or removed),
 *    of a verified organisation, with a new closing date in the future and at most 181 days ahead.
 *    Reopening changes only the status, the closing date, the closing fields and the reopening
 *    fields; the rest of a closed posting stays frozen. Everything else in the guard is unchanged.
 */
return new class extends Migration
{
    /** postings_guard() as it stands before this migration (900600, read from the database). */
    private const GUARD_BEFORE = <<<'SQL'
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

    private const GUARD_AFTER = <<<'SQL'
            CREATE OR REPLACE FUNCTION postings_guard() RETURNS trigger AS $$
            DECLARE
                org record;
                reopening boolean;
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'draft' OR NEW.published_at IS NOT NULL OR NEW.reopen_count <> 0 OR NEW.reopened_at IS NOT NULL THEN
                        RAISE EXCEPTION 'A new posting starts as a draft.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                IF NEW.organisation_id <> OLD.organisation_id OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A posting cannot move to another organisation.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                reopening := OLD.status = 'closed' AND NEW.status = 'published';

                -- Allowed status changes.
                IF NEW.status <> OLD.status AND NOT (
                    (OLD.status = 'draft' AND NEW.status = 'published')
                    OR (OLD.status = 'published' AND NEW.status = 'closed')
                    OR (OLD.status = 'closed' AND NEW.status = 'archived')
                    OR reopening
                ) THEN
                    RAISE EXCEPTION 'A posting cannot move from % to %.', OLD.status, NEW.status USING ERRCODE = 'check_violation';
                END IF;

                -- M3.9.2 (J5): the one reopening of a posting closed early by hand.
                IF reopening THEN
                    IF OLD.closed_reason IS DISTINCT FROM 'by_hand' OR OLD.reopen_count <> 0 OR NEW.reopen_count <> 1
                       OR OLD.closed_at IS NULL OR OLD.closed_at < now() - interval '30 days'
                       OR NEW.closes_at IS NULL OR NEW.closes_at <= now() OR NEW.closes_at > now() + interval '181 days'
                       OR NEW.closed_at IS NOT NULL OR NEW.closed_reason IS NOT NULL OR NEW.reopened_at IS NULL
                       OR NEW.moderation_status <> 'visible' THEN
                        RAISE EXCEPTION 'Only a posting closed early can be reopened, once, within 30 days, with a future closing date.' USING ERRCODE = 'check_violation';
                    END IF;
                    SELECT verification_status, verification_expires_at, suspended_at INTO org FROM organisations WHERE id = NEW.organisation_id FOR SHARE;
                    IF org.verification_status <> 'verified' OR org.verification_expires_at <= now() OR org.suspended_at IS NOT NULL THEN
                        RAISE EXCEPTION 'Only a verified organisation can reopen a posting.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF (to_jsonb(NEW) - ARRAY['status', 'closes_at', 'closed_at', 'closed_reason', 'reopened_at', 'reopen_count', 'updated_at', 'created_by', 'search_vector'])
                        IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['status', 'closes_at', 'closed_at', 'closed_reason', 'reopened_at', 'reopen_count', 'updated_at', 'created_by', 'search_vector']) THEN
                        RAISE EXCEPTION 'Reopening changes only the closing date.' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    RETURN NEW;
                END IF;

                -- The reopening record never changes otherwise.
                IF NEW.reopen_count <> OLD.reopen_count OR NEW.reopened_at IS DISTINCT FROM OLD.reopened_at THEN
                    RAISE EXCEPTION 'A posting is reopened only from closed.' USING ERRCODE = 'insufficient_privilege';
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
            $table->timestampTz('reopened_at')->nullable();
            $table->smallInteger('reopen_count')->default(0);
        });
        DB::unprepared('ALTER TABLE postings ADD CONSTRAINT postings_reopen_count_check CHECK (reopen_count IN (0, 1) AND ((reopen_count = 1) = (reopened_at IS NOT NULL)));');
        DB::unprepared(self::GUARD_AFTER);
    }

    public function down(): void
    {
        DB::unprepared(self::GUARD_BEFORE);
        DB::unprepared('ALTER TABLE postings DROP CONSTRAINT IF EXISTS postings_reopen_count_check;');
        Schema::table('postings', function (Blueprint $table) {
            $table->dropColumn(['reopened_at', 'reopen_count']);
        });
    }
};
