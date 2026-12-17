<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * M8.9 cohorts and sponsored learning (M8_9_PLAN §4.1, D-258, S1 to S16).
 *  - learning_cohorts: an organisation provider's group of learners: name, note, places, dates, state
 *    (draft → open → closed → archived, S2), an optional sponsoring partner agreement (S8) and a cohort link (S5);
 *  - learning_cohort_courses: 1 to 10 of the provider's own courses;
 *  - learning_cohort_invitations: kept by email until someone joins (S4); the email is cleared later (S14);
 *  - learning_cohort_members: who joined, by invitation or link, and when they left (S6, S7);
 *  - learning_cohort_enrolments: the enrolments a member has through the cohort, made by it or linked (S6);
 *  - learning_cohort_events: the append-only history.
 * learning_enrolments gains the rule that a sponsored enrolment names its agreement, and only then.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_cohorts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->foreignUuid('provider_id')->constrained('learning_providers')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('note', 1000)->nullable();
            $table->integer('places');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 10)->default('draft');
            $table->foreignUuid('partner_agreement_id')->nullable()->constrained('partner_agreements')->restrictOnDelete();
            $table->string('link_code', 24)->nullable()->unique();
            $table->boolean('link_enabled')->default(false);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
            $table->index(['organisation_id', 'status']);
        });
        Schema::create('learning_cohort_courses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('cohort_id')->constrained('learning_cohorts')->cascadeOnDelete();
            $table->foreignUuid('course_id')->constrained('learning_courses')->cascadeOnDelete();
            $table->smallInteger('position');
            $table->unique(['cohort_id', 'course_id']);
        });
        Schema::create('learning_cohort_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('cohort_id')->constrained('learning_cohorts')->cascadeOnDelete();
            $table->string('email', 190)->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('status', 10)->default('sent');
            $table->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('sent_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index(['cohort_id', 'status']);
            $table->index(['email', 'status']);
        });
        Schema::create('learning_cohort_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('cohort_id')->constrained('learning_cohorts')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('through', 10);
            $table->foreignUuid('invitation_id')->nullable()->constrained('learning_cohort_invitations')->nullOnDelete();
            $table->timestampTz('joined_at');
            $table->timestampTz('left_at')->nullable();
            $table->timestampsTz();
            $table->unique(['cohort_id', 'user_id']);
        });
        Schema::create('learning_cohort_enrolments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('member_id')->constrained('learning_cohort_members')->cascadeOnDelete();
            $table->foreignUuid('enrolment_id')->constrained('learning_enrolments')->cascadeOnDelete();
            $table->boolean('made_by_cohort');
            $table->timestampTz('created_at');
            $table->unique(['member_id', 'enrolment_id']);
        });
        Schema::create('learning_cohort_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('cohort_id')->constrained('learning_cohorts')->cascadeOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 20);
            $table->integer('count')->nullable();
            $table->timestampTz('created_at');
            $table->index(['cohort_id', 'created_at']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_cohorts
                ADD CONSTRAINT learning_cohorts_status_check CHECK (status IN ('draft', 'open', 'closed', 'archived')),
                ADD CONSTRAINT learning_cohorts_name_check CHECK (char_length(btrim(name)) BETWEEN 3 AND 120),
                ADD CONSTRAINT learning_cohorts_note_check CHECK (note IS NULL OR char_length(note) <= 1000),
                ADD CONSTRAINT learning_cohorts_places_check CHECK (places BETWEEN 1 AND 1000),
                ADD CONSTRAINT learning_cohorts_dates_check CHECK (ends_on IS NULL OR ends_on >= starts_on),
                ADD CONSTRAINT learning_cohorts_link_check CHECK (NOT link_enabled OR link_code IS NOT NULL),
                ADD CONSTRAINT learning_cohorts_code_check CHECK (link_code IS NULL OR link_code ~ '^[2-9A-HJ-NP-Za-km-z]{24}$');
            ALTER TABLE learning_cohort_courses
                ADD CONSTRAINT learning_cohort_courses_position_check CHECK (position BETWEEN 1 AND 10);
            ALTER TABLE learning_cohort_invitations
                ADD CONSTRAINT learning_cohort_invitations_status_check CHECK (status IN ('sent', 'joined', 'declined', 'expired', 'cancelled')),
                ADD CONSTRAINT learning_cohort_invitations_email_check CHECK (email IS NULL OR (email = lower(email) AND position('@' in email) > 1)),
                ADD CONSTRAINT learning_cohort_invitations_sent_check CHECK (status <> 'sent' OR (email IS NOT NULL AND decided_at IS NULL)),
                ADD CONSTRAINT learning_cohort_invitations_joined_check CHECK (status <> 'joined' OR user_id IS NOT NULL);
            CREATE UNIQUE INDEX learning_cohort_invitations_one_open ON learning_cohort_invitations (cohort_id, email) WHERE status = 'sent';
            ALTER TABLE learning_cohort_members
                ADD CONSTRAINT learning_cohort_members_through_check CHECK (through IN ('invitation', 'link')),
                ADD CONSTRAINT learning_cohort_members_left_check CHECK (left_at IS NULL OR left_at >= joined_at);
            ALTER TABLE learning_cohort_events
                ADD CONSTRAINT learning_cohort_events_event_check CHECK (event IN ('created', 'edited', 'opened', 'closed', 'archived',
                    'courses_changed', 'agreement_linked', 'agreement_removed', 'invited', 'invitation_cancelled', 'joined', 'declined',
                    'left', 'link_on', 'link_off', 'link_replaced'));
            -- S8: a sponsored enrolment names its agreement, and only a sponsored one does.
            ALTER TABLE learning_enrolments
                ADD CONSTRAINT learning_enrolments_sponsored_check CHECK ((source = 'sponsored') = (partner_agreement_id IS NOT NULL));

            -- S8: an agreement a cohort may link to: approved, current, and covering the organisation through an
            -- approved, unrevoked sponsored grant.
            CREATE OR REPLACE FUNCTION learning_cohort_agreement_ok(p_agreement uuid, p_organisation uuid) RETURNS boolean AS $$
                SELECT EXISTS (
                    SELECT 1 FROM partner_agreements a
                    JOIN entitlement_grants g ON g.agreement_id = a.id
                    WHERE a.id = p_agreement AND a.status = 'approved' AND a.starts_at <= now() AND a.ends_at > now()
                      AND g.organisation_id = p_organisation AND g.status = 'approved' AND g.revoked_at IS NULL AND g.ends_at > now());
            $$ LANGUAGE sql STABLE;

            -- S1, S2, S8: a cohort belongs to an approved organisation provider of its organisation; its state only
            -- moves forward; the agreement is chosen while draft, before anyone joins; places never fall below the
            -- members.
            CREATE OR REPLACE FUNCTION learning_cohorts_guard() RETURNS trigger AS $$
            DECLARE members integer;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF EXISTS (SELECT 1 FROM organisations WHERE id = OLD.organisation_id)
                       AND EXISTS (SELECT 1 FROM learning_providers WHERE id = OLD.provider_id) THEN
                        RAISE EXCEPTION 'A cohort is archived, not deleted.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN OLD;
                END IF;
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'draft' OR NEW.link_enabled OR NOT EXISTS (
                        SELECT 1 FROM learning_providers p WHERE p.id = NEW.provider_id AND p.organisation_id = NEW.organisation_id AND p.status = 'approved') THEN
                        RAISE EXCEPTION 'A cohort starts as a draft of an approved organisation provider.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.partner_agreement_id IS NOT NULL AND NOT learning_cohort_agreement_ok(NEW.partner_agreement_id, NEW.organisation_id) THEN
                        RAISE EXCEPTION 'This agreement does not cover the organisation.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF NEW.organisation_id IS DISTINCT FROM OLD.organisation_id OR NEW.provider_id IS DISTINCT FROM OLD.provider_id
                   OR (NEW.created_by IS DISTINCT FROM OLD.created_by AND NEW.created_by IS NOT NULL) THEN
                    RAISE EXCEPTION 'A cohort keeps its organisation, provider and creator.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status IS DISTINCT FROM OLD.status AND NOT (
                       (OLD.status = 'draft' AND NEW.status IN ('open', 'archived'))
                    OR (OLD.status = 'open' AND NEW.status = 'closed')
                    OR (OLD.status = 'closed' AND NEW.status = 'archived')) THEN
                    RAISE EXCEPTION 'A cohort can''t move from % to %.', OLD.status, NEW.status USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status = 'open' AND OLD.status = 'draft' AND NOT EXISTS (SELECT 1 FROM learning_cohort_courses WHERE cohort_id = NEW.id) THEN
                    RAISE EXCEPTION 'A cohort needs at least one course before it opens.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.link_enabled AND NEW.status <> 'open' THEN
                    RAISE EXCEPTION 'The cohort link works only while the cohort is open.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.partner_agreement_id IS DISTINCT FROM OLD.partner_agreement_id THEN
                    IF OLD.status <> 'draft' OR EXISTS (SELECT 1 FROM learning_cohort_members WHERE cohort_id = NEW.id) THEN
                        RAISE EXCEPTION 'The sponsoring agreement is chosen while the cohort is a draft.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.partner_agreement_id IS NOT NULL AND NOT learning_cohort_agreement_ok(NEW.partner_agreement_id, NEW.organisation_id) THEN
                        RAISE EXCEPTION 'This agreement does not cover the organisation.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF NEW.places < OLD.places THEN
                    SELECT count(*) INTO members FROM learning_cohort_members WHERE cohort_id = NEW.id AND left_at IS NULL;
                    IF NEW.places < members THEN
                        RAISE EXCEPTION 'Places can''t fall below the % learners who joined.', members USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                NEW.updated_at := now();
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_cohorts_guard BEFORE INSERT OR UPDATE OR DELETE ON learning_cohorts
                FOR EACH ROW EXECUTE FUNCTION learning_cohorts_guard();

            -- S2: a cohort holds 1 to 10 of its provider's own courses, changed while draft or open.
            CREATE OR REPLACE FUNCTION learning_cohort_courses_guard() RETURNS trigger AS $$
            DECLARE c learning_cohorts%ROWTYPE;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.cohort_id IS DISTINCT FROM OLD.cohort_id OR NEW.course_id IS DISTINCT FROM OLD.course_id THEN
                        RAISE EXCEPTION 'A cohort course keeps its cohort and course.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                SELECT * INTO c FROM learning_cohorts WHERE id = NEW.cohort_id;
                IF c.status NOT IN ('draft', 'open') THEN
                    RAISE EXCEPTION 'The courses of a closed cohort don''t change.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM learning_courses WHERE id = NEW.course_id AND provider_id = c.provider_id) THEN
                    RAISE EXCEPTION 'A cohort takes only its provider''s own courses.' USING ERRCODE = 'check_violation';
                END IF;
                IF (SELECT count(*) FROM learning_cohort_courses WHERE cohort_id = NEW.cohort_id) >= 10 THEN
                    RAISE EXCEPTION 'A cohort has at most 10 courses.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_cohort_courses_guard BEFORE INSERT OR UPDATE ON learning_cohort_courses
                FOR EACH ROW EXECUTE FUNCTION learning_cohort_courses_guard();

            -- S4, S10, S14: invitations go out while the cohort is open; each is decided once; an ended one may lose its
            -- email.
            CREATE OR REPLACE FUNCTION learning_cohort_invitations_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'sent' OR NEW.user_id IS NOT NULL
                       OR NOT EXISTS (SELECT 1 FROM learning_cohorts WHERE id = NEW.cohort_id AND status = 'open') THEN
                        RAISE EXCEPTION 'Invitations are sent while the cohort is open.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF NEW.cohort_id IS DISTINCT FROM OLD.cohort_id OR NEW.sent_at IS DISTINCT FROM OLD.sent_at OR NEW.expires_at IS DISTINCT FROM OLD.expires_at
                   OR (NEW.sent_by IS DISTINCT FROM OLD.sent_by AND NEW.sent_by IS NOT NULL)
                   OR (NEW.user_id IS DISTINCT FROM OLD.user_id AND NOT (OLD.user_id IS NULL AND NEW.status = 'joined' AND OLD.status = 'sent'))
                   OR (NEW.email IS DISTINCT FROM OLD.email AND NOT (NEW.email IS NULL AND NEW.status <> 'sent'))
                   OR (NEW.decided_at IS DISTINCT FROM OLD.decided_at AND NOT (OLD.decided_at IS NULL AND OLD.status = 'sent')) THEN
                    RAISE EXCEPTION 'An invitation keeps what it was sent with.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status IS DISTINCT FROM OLD.status AND NOT (OLD.status = 'sent' AND NEW.status IN ('joined', 'declined', 'expired', 'cancelled')) THEN
                    RAISE EXCEPTION 'An invitation is decided once.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status IS DISTINCT FROM OLD.status AND NEW.decided_at IS NULL THEN
                    NEW.decided_at := now();
                END IF;
                NEW.updated_at := now();
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_cohort_invitations_guard BEFORE INSERT OR UPDATE ON learning_cohort_invitations
                FOR EACH ROW EXECUTE FUNCTION learning_cohort_invitations_guard();

            -- S6, S7: people join an open cohort within its places; leaving and coming back only move left_at.
            CREATE OR REPLACE FUNCTION learning_cohort_members_guard() RETURNS trigger AS $$
            DECLARE c learning_cohorts%ROWTYPE;
            BEGIN
                IF TG_OP = 'UPDATE' AND (NEW.cohort_id IS DISTINCT FROM OLD.cohort_id OR NEW.user_id IS DISTINCT FROM OLD.user_id
                   OR NEW.through IS DISTINCT FROM OLD.through OR NEW.joined_at IS DISTINCT FROM OLD.joined_at
                   OR (NEW.invitation_id IS DISTINCT FROM OLD.invitation_id AND NEW.invitation_id IS NOT NULL)) THEN
                    RAISE EXCEPTION 'A cohort member keeps their cohort and how they joined.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'INSERT' OR (OLD.left_at IS NOT NULL AND NEW.left_at IS NULL) THEN
                    SELECT * INTO c FROM learning_cohorts WHERE id = NEW.cohort_id;
                    IF c.status <> 'open' THEN
                        RAISE EXCEPTION 'People join a cohort while it is open.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF (SELECT count(*) FROM learning_cohort_members WHERE cohort_id = NEW.cohort_id AND left_at IS NULL AND id <> NEW.id) >= c.places THEN
                        RAISE EXCEPTION 'This cohort is full.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF TG_OP = 'UPDATE' THEN
                    NEW.updated_at := now();
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_cohort_members_guard BEFORE INSERT OR UPDATE ON learning_cohort_members
                FOR EACH ROW EXECUTE FUNCTION learning_cohort_members_guard();

            -- S6, S8: a member's cohort enrolments are their own, in the cohort's courses; one the cohort made carries
            -- its source and agreement.
            CREATE OR REPLACE FUNCTION learning_cohort_enrolments_guard() RETURNS trigger AS $$
            DECLARE m learning_cohort_members%ROWTYPE; c learning_cohorts%ROWTYPE; e learning_enrolments%ROWTYPE;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'A cohort enrolment does not change.' USING ERRCODE = 'check_violation';
                END IF;
                SELECT * INTO m FROM learning_cohort_members WHERE id = NEW.member_id;
                SELECT * INTO c FROM learning_cohorts WHERE id = m.cohort_id;
                SELECT * INTO e FROM learning_enrolments WHERE id = NEW.enrolment_id;
                IF e.user_id <> m.user_id OR NOT EXISTS (SELECT 1 FROM learning_cohort_courses WHERE cohort_id = c.id AND course_id = e.course_id) THEN
                    RAISE EXCEPTION 'A cohort enrolment is the member''s own, in one of the cohort''s courses.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.made_by_cohort AND NOT (
                       (c.partner_agreement_id IS NULL AND e.source = 'cohort')
                    OR (c.partner_agreement_id IS NOT NULL AND e.source = 'sponsored' AND e.partner_agreement_id = c.partner_agreement_id)) THEN
                    RAISE EXCEPTION 'An enrolment made by a cohort carries the cohort''s source and agreement.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_cohort_enrolments_guard BEFORE INSERT OR UPDATE ON learning_cohort_enrolments
                FOR EACH ROW EXECUTE FUNCTION learning_cohort_enrolments_guard();

            -- The history is append-only; a deleted actor's key may become empty; it goes with its cohort.
            CREATE OR REPLACE FUNCTION learning_cohort_events_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' AND NOT EXISTS (SELECT 1 FROM learning_cohorts WHERE id = OLD.cohort_id) THEN
                    RETURN OLD;
                END IF;
                IF TG_OP = 'UPDATE' AND NEW.actor_id IS NULL AND OLD.actor_id IS NOT NULL AND NEW.cohort_id = OLD.cohort_id
                   AND NEW.event = OLD.event AND NEW.count IS NOT DISTINCT FROM OLD.count AND NEW.created_at = OLD.created_at THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'Cohort history is append-only.' USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_cohort_events_guard BEFORE UPDATE OR DELETE ON learning_cohort_events
                FOR EACH ROW EXECUTE FUNCTION learning_cohort_events_guard();
        SQL);
    }

    public function down(): void
    {
        abort_if(DB::table('learning_cohorts')->exists(), 409, 'Cohorts exist; this migration cannot be rolled back.');
        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_enrolments DROP CONSTRAINT IF EXISTS learning_enrolments_sponsored_check;
            DROP TABLE IF EXISTS learning_cohort_events;
            DROP TABLE IF EXISTS learning_cohort_enrolments;
            DROP TABLE IF EXISTS learning_cohort_members;
            DROP TABLE IF EXISTS learning_cohort_invitations;
            DROP TABLE IF EXISTS learning_cohort_courses;
            DROP TABLE IF EXISTS learning_cohorts;
            DROP FUNCTION IF EXISTS learning_cohort_events_guard();
            DROP FUNCTION IF EXISTS learning_cohort_enrolments_guard();
            DROP FUNCTION IF EXISTS learning_cohort_members_guard();
            DROP FUNCTION IF EXISTS learning_cohort_invitations_guard();
            DROP FUNCTION IF EXISTS learning_cohort_courses_guard();
            DROP FUNCTION IF EXISTS learning_cohorts_guard();
            DROP FUNCTION IF EXISTS learning_cohort_agreement_ok(uuid, uuid);
        SQL);
    }
};
