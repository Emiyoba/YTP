<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M5a (M5A_PLAN, D-139): entitlements service, partner agreements and grants.
 *  - entitlement_definitions: the feature catalogue with each feature's free default. Rows are set by
 *    migrations only (E6): the guard refuses any change, so a later migration that changes a free
 *    default disables the guard for its own statement and passes the D-085 gates;
 *  - partner_agreements (+ partner_agreement_terms): a signed agreement, requested by one finance
 *    officer and approved by another; its terms (feature and value) never change; cancelling is asked
 *    by one person and confirmed by another, and revokes its grants;
 *  - entitlement_grants: what an account holds beyond the free default. Individual grants
 *    (complimentary, staff correction) are requested by one person and approved by another; sponsored
 *    grants come from an approved agreement, within its terms, its dates and its number of
 *    organisations (E8). At most 12 months (E3). Never edited: decided once, revoked once;
 *  - entitlement_requests: an organisation asking for more (E7, E9): one open per organisation and
 *    feature; decided once;
 *  - entitlement_refusals: when a limit refused an account, at most one row an hour (for the report;
 *    organisations only in M5a, never a young person's details, E10).
 * Grants, requests and refusals go with the account or organisation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entitlement_definitions', function (Blueprint $table) {
            $table->string('code', 60)->primary();
            $table->string('name', 120);
            $table->string('description', 500);
            $table->string('kind', 8);
            $table->string('subject', 12);
            $table->integer('free_value');
            $table->string('period', 12)->nullable();
            $table->integer('max_value');
            $table->string('unit', 40)->nullable();
            $table->timestampsTz();
        });

        Schema::create('partner_agreements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 60)->unique();
            $table->string('partner_name', 120);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->integer('max_organisations');
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_email', 190)->nullable();
            $table->string('notes', 1000);
            $table->string('status', 10);
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignUuid('cancel_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('cancel_requested_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'ends_at']);
        });

        Schema::create('partner_agreement_terms', function (Blueprint $table) {
            $table->foreignUuid('agreement_id')->constrained('partner_agreements')->cascadeOnDelete();
            $table->string('feature', 60);
            $table->foreign('feature')->references('code')->on('entitlement_definitions')->restrictOnDelete();
            $table->integer('value');
            $table->primary(['agreement_id', 'feature']);
        });

        Schema::create('entitlement_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 60);
            $table->foreign('feature')->references('code')->on('entitlement_definitions')->restrictOnDelete();
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500);
            $table->integer('value_asked')->nullable();
            $table->string('status', 10);
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('message', 500)->nullable();
            $table->uuid('grant_id')->nullable();
            $table->timestampsTz();
            $table->index(['organisation_id', 'feature', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('entitlement_grants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('feature', 60);
            $table->foreign('feature')->references('code')->on('entitlement_definitions')->restrictOnDelete();
            $table->foreignUuid('organisation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('source', 20);
            $table->integer('value');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('reason', 500);
            $table->foreignUuid('agreement_id')->nullable()->constrained('partner_agreements')->cascadeOnDelete();
            $table->foreignUuid('request_id')->nullable()->constrained('entitlement_requests')->nullOnDelete();
            $table->string('status', 10);
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignUuid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 500)->nullable();
            $table->timestampsTz();
            $table->index(['organisation_id', 'feature', 'status']);
            $table->index(['user_id', 'feature', 'status']);
            $table->index(['status', 'ends_at']);
            $table->index('agreement_id');
        });

        Schema::table('entitlement_requests', function (Blueprint $table) {
            $table->foreign('grant_id')->references('id')->on('entitlement_grants')->nullOnDelete();
        });

        Schema::create('entitlement_refusals', function (Blueprint $table) {
            $table->id();
            $table->string('feature', 60);
            $table->foreign('feature')->references('code')->on('entitlement_definitions')->restrictOnDelete();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->integer('limit_value');
            $table->timestampTz('hour');
            $table->timestampTz('created_at');
            $table->unique(['feature', 'organisation_id', 'hour']);
            $table->index(['created_at']);
        });

        DB::table('entitlement_definitions')->insert([
            'code' => 'employer.invitations', 'name' => 'Invitations to apply',
            'description' => 'How many young people an organisation may invite to apply in any 24 hours.',
            'kind' => 'limit', 'subject' => 'organisation', 'free_value' => 20, 'period' => 'rolling_24h',
            'max_value' => 1000, 'unit' => 'invitations', 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::unprepared(<<<'SQL'
            ALTER TABLE entitlement_definitions
                ADD CONSTRAINT entitlement_definitions_code_check CHECK (code ~ '^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$'),
                ADD CONSTRAINT entitlement_definitions_kind_check CHECK (kind IN ('boolean', 'limit')),
                ADD CONSTRAINT entitlement_definitions_subject_check CHECK (subject IN ('person', 'organisation')),
                ADD CONSTRAINT entitlement_definitions_shape_check CHECK (
                    (kind = 'boolean' AND period IS NULL AND free_value IN (0, 1) AND max_value = 1)
                    OR (kind = 'limit' AND period IN ('rolling_24h', 'day', 'month') AND free_value >= 0 AND max_value > free_value));

            ALTER TABLE partner_agreements
                ADD CONSTRAINT partner_agreements_status_check CHECK (status IN ('requested', 'approved', 'rejected', 'withdrawn', 'cancelled')),
                ADD CONSTRAINT partner_agreements_dates_check CHECK (ends_at > starts_at AND ends_at <= starts_at + interval '5 years'),
                ADD CONSTRAINT partner_agreements_max_check CHECK (max_organisations BETWEEN 1 AND 1000),
                ADD CONSTRAINT partner_agreements_text_check CHECK (char_length(btrim(partner_name)) >= 2
                    AND char_length(btrim(reference)) >= 2 AND char_length(btrim(notes)) >= 10),
                ADD CONSTRAINT partner_agreements_two_people_check CHECK (status = 'withdrawn' OR decided_by IS NULL
                    OR requested_by IS NULL OR decided_by <> requested_by),
                ADD CONSTRAINT partner_agreements_decided_check CHECK ((status = 'requested') = (decided_at IS NULL)),
                ADD CONSTRAINT partner_agreements_cancel_check CHECK (
                    (cancel_requested_at IS NULL OR (status IN ('approved', 'cancelled') AND char_length(btrim(cancel_reason)) >= 10))
                    AND ((status = 'cancelled') = (cancelled_at IS NOT NULL))
                    AND (status <> 'cancelled' OR cancel_requested_at IS NOT NULL)
                    AND ((cancel_requested_at IS NULL) = (cancel_reason IS NULL))
                    AND (cancelled_by IS NULL OR cancel_requested_by IS NULL OR cancelled_by <> cancel_requested_by));

            ALTER TABLE partner_agreement_terms
                ADD CONSTRAINT partner_agreement_terms_value_check CHECK (value >= 1);

            ALTER TABLE entitlement_requests
                ADD CONSTRAINT entitlement_requests_status_check CHECK (status IN ('open', 'granted', 'declined', 'withdrawn')),
                ADD CONSTRAINT entitlement_requests_reason_check CHECK (char_length(btrim(reason)) >= 10),
                ADD CONSTRAINT entitlement_requests_value_check CHECK (value_asked IS NULL OR value_asked >= 1),
                ADD CONSTRAINT entitlement_requests_decided_check CHECK ((status = 'open') = (decided_at IS NULL)),
                ADD CONSTRAINT entitlement_requests_declined_check CHECK (status <> 'declined' OR char_length(btrim(message)) >= 10),
                ADD CONSTRAINT entitlement_requests_granted_check CHECK (grant_id IS NULL OR status = 'granted');
            CREATE UNIQUE INDEX entitlement_requests_one_open ON entitlement_requests (organisation_id, feature) WHERE status = 'open';
            CREATE UNIQUE INDEX entitlement_grants_one_per_agreement ON entitlement_grants (agreement_id, organisation_id, feature)
                WHERE agreement_id IS NOT NULL AND revoked_at IS NULL;

            ALTER TABLE entitlement_grants
                ADD CONSTRAINT entitlement_grants_source_check CHECK (source IN ('sponsored', 'complimentary', 'staff_correction')),
                ADD CONSTRAINT entitlement_grants_status_check CHECK (status IN ('requested', 'approved', 'rejected', 'cancelled')),
                ADD CONSTRAINT entitlement_grants_holder_check CHECK ((organisation_id IS NULL) <> (user_id IS NULL)),
                ADD CONSTRAINT entitlement_grants_value_check CHECK (value >= 0),
                ADD CONSTRAINT entitlement_grants_dates_check CHECK (ends_at > starts_at AND ends_at <= starts_at + interval '12 months'),
                ADD CONSTRAINT entitlement_grants_reason_check CHECK (char_length(btrim(reason)) >= 10),
                ADD CONSTRAINT entitlement_grants_agreement_check CHECK ((source = 'sponsored') = (agreement_id IS NOT NULL)),
                -- Individual grants are decided by a second person; sponsored grants by their agreement.
                ADD CONSTRAINT entitlement_grants_two_people_check CHECK (source = 'sponsored' OR status = 'cancelled'
                    OR decided_by IS NULL OR requested_by IS NULL OR decided_by <> requested_by),
                ADD CONSTRAINT entitlement_grants_decided_check CHECK ((status = 'requested') = (decided_at IS NULL)),
                ADD CONSTRAINT entitlement_grants_revoked_check CHECK (
                    (revoked_at IS NULL AND revoke_reason IS NULL AND revoked_by IS NULL)
                    OR (revoked_at IS NOT NULL AND status = 'approved' AND char_length(btrim(revoke_reason)) >= 10));

            -- The definition rules a grant must keep: the right holder, a value within the feature's limits.
            -- Sponsored grants also keep to their approved agreement: its terms, its dates and its number of
            -- organisations (E8). Counted under the agreement row's lock.
            CREATE OR REPLACE FUNCTION entitlement_grants_insert_guard() RETURNS trigger AS $$
            DECLARE d entitlement_definitions%ROWTYPE; a partner_agreements%ROWTYPE; term integer; covered integer;
            BEGIN
                SELECT * INTO d FROM entitlement_definitions WHERE code = NEW.feature;
                IF (d.subject = 'organisation') <> (NEW.organisation_id IS NOT NULL) THEN
                    RAISE EXCEPTION 'This feature is held by %s only.', d.subject USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.value > d.max_value OR NEW.value <= d.free_value AND d.kind = 'limit' THEN
                    RAISE EXCEPTION 'A grant must be above the free default and at most %.', d.max_value USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.revoked_at IS NOT NULL THEN
                    RAISE EXCEPTION 'A grant starts not revoked.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.source = 'sponsored' THEN
                    SELECT * INTO a FROM partner_agreements WHERE id = NEW.agreement_id FOR UPDATE;
                    SELECT value INTO term FROM partner_agreement_terms WHERE agreement_id = NEW.agreement_id AND feature = NEW.feature;
                    IF a.status <> 'approved' OR a.cancel_requested_at IS NOT NULL OR term IS NULL OR NEW.value <> term
                       OR NEW.status <> 'approved' OR NEW.starts_at < a.starts_at OR NEW.ends_at > a.ends_at
                       OR NEW.organisation_id IS NULL THEN
                        RAISE EXCEPTION 'A sponsored grant keeps to its approved agreement.' USING ERRCODE = 'check_violation';
                    END IF;
                    SELECT count(DISTINCT organisation_id) INTO covered FROM entitlement_grants
                        WHERE agreement_id = NEW.agreement_id AND revoked_at IS NULL AND organisation_id <> NEW.organisation_id;
                    IF covered >= a.max_organisations THEN
                        RAISE EXCEPTION 'The agreement already covers its most organisations.' USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF NEW.status <> 'requested' OR NEW.requested_by IS NULL THEN
                    RAISE EXCEPTION 'An individual grant starts requested, by a person.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER entitlement_grants_insert_guard BEFORE INSERT ON entitlement_grants
                FOR EACH ROW EXECUTE FUNCTION entitlement_grants_insert_guard();

            -- A grant is decided once and revoked once; what was granted never changes.
            CREATE OR REPLACE FUNCTION entitlement_grants_guard() RETURNS trigger AS $$
            DECLARE people text[] := ARRAY['requested_by', 'decided_by', 'revoked_by', 'request_id'];
            BEGIN
                -- Allowed: clearing a deleted account or request from the record.
                IF (to_jsonb(NEW) - people) = (to_jsonb(OLD) - people)
                   AND (NEW.requested_by IS NULL OR NEW.requested_by = OLD.requested_by)
                   AND (NEW.decided_by IS NULL OR NEW.decided_by = OLD.decided_by)
                   AND (NEW.revoked_by IS NULL OR NEW.revoked_by = OLD.revoked_by)
                   AND (NEW.request_id IS NULL OR NEW.request_id = OLD.request_id) THEN
                    RETURN NEW;
                END IF;
                IF NEW.feature <> OLD.feature OR NEW.organisation_id IS DISTINCT FROM OLD.organisation_id
                   OR NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.source <> OLD.source OR NEW.value <> OLD.value
                   OR NEW.starts_at <> OLD.starts_at OR NEW.ends_at <> OLD.ends_at OR NEW.reason <> OLD.reason
                   OR NEW.agreement_id IS DISTINCT FROM OLD.agreement_id OR NEW.request_id IS DISTINCT FROM OLD.request_id
                   OR NEW.requested_by IS DISTINCT FROM OLD.requested_by OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'What a grant gives never changes; revoke it and make a new one.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF OLD.status <> NEW.status THEN
                    IF OLD.status <> 'requested' OR OLD.revoked_at IS NOT NULL THEN
                        RAISE EXCEPTION 'A grant is decided once.' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    IF NEW.revoked_at IS NOT NULL THEN
                        RAISE EXCEPTION 'A grant is decided before it can be revoked.' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    IF NEW.status = 'cancelled' AND NEW.decided_by IS DISTINCT FROM OLD.requested_by THEN
                        RAISE EXCEPTION 'Only the requester cancels a grant request.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF NEW.decided_by IS DISTINCT FROM OLD.decided_by OR NEW.decided_at IS DISTINCT FROM OLD.decided_at
                   OR NEW.decision_note IS DISTINCT FROM OLD.decision_note OR OLD.revoked_at IS NOT NULL THEN
                    RAISE EXCEPTION 'A grant is decided once and revoked once.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER entitlement_grants_guard BEFORE UPDATE ON entitlement_grants
                FOR EACH ROW EXECUTE FUNCTION entitlement_grants_guard();

            -- An agreement is decided once; what it covers never changes; cancelling is asked once and
            -- then confirmed or withdrawn by someone else (the request is cleared).
            CREATE OR REPLACE FUNCTION partner_agreements_guard() RETURNS trigger AS $$
            DECLARE people text[] := ARRAY['requested_by', 'decided_by', 'cancel_requested_by', 'cancelled_by'];
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'requested' OR NEW.requested_by IS NULL OR NEW.cancel_requested_at IS NOT NULL THEN
                        RAISE EXCEPTION 'An agreement starts requested, by a person.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF (to_jsonb(NEW) - people) = (to_jsonb(OLD) - people)
                   AND (NEW.requested_by IS NULL OR NEW.requested_by = OLD.requested_by)
                   AND (NEW.decided_by IS NULL OR NEW.decided_by = OLD.decided_by)
                   AND (NEW.cancel_requested_by IS NULL OR NEW.cancel_requested_by = OLD.cancel_requested_by)
                   AND (NEW.cancelled_by IS NULL OR NEW.cancelled_by = OLD.cancelled_by) THEN
                    RETURN NEW;
                END IF;
                IF NEW.reference <> OLD.reference OR NEW.partner_name <> OLD.partner_name OR NEW.starts_at <> OLD.starts_at
                   OR NEW.ends_at <> OLD.ends_at OR NEW.max_organisations <> OLD.max_organisations
                   OR NEW.contact_name IS DISTINCT FROM OLD.contact_name OR NEW.contact_email IS DISTINCT FROM OLD.contact_email
                   OR NEW.notes <> OLD.notes OR NEW.requested_by IS DISTINCT FROM OLD.requested_by OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'An agreement never changes; make a new one.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF OLD.status IN ('rejected', 'withdrawn', 'cancelled') THEN
                    RAISE EXCEPTION 'This agreement is closed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF OLD.status = 'requested' THEN
                    IF NEW.status NOT IN ('approved', 'rejected', 'withdrawn') OR NEW.cancel_requested_at IS NOT NULL THEN
                        RAISE EXCEPTION 'An agreement is decided once.' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    IF NEW.status = 'withdrawn' AND NEW.decided_by IS DISTINCT FROM OLD.requested_by THEN
                        RAISE EXCEPTION 'Only the requester withdraws an agreement.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                -- Approved: only the cancellation may move.
                IF OLD.cancel_requested_at IS NOT NULL AND NEW.cancel_requested_at IS NOT NULL
                   AND (NEW.cancel_requested_at <> OLD.cancel_requested_at OR NEW.cancel_reason <> OLD.cancel_reason
                        OR NEW.cancel_requested_by IS DISTINCT FROM OLD.cancel_requested_by) THEN
                    RAISE EXCEPTION 'A cancellation is asked once.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.status = 'cancelled' AND (OLD.cancel_requested_at IS NULL OR NEW.cancelled_by IS NULL
                   OR NEW.cancelled_by = OLD.cancel_requested_by) THEN
                    RAISE EXCEPTION 'A cancellation is confirmed by someone other than the person who asked.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.decided_by IS DISTINCT FROM OLD.decided_by OR NEW.decided_at IS DISTINCT FROM OLD.decided_at
                   OR NEW.decision_note IS DISTINCT FROM OLD.decision_note OR NEW.status NOT IN ('approved', 'cancelled') THEN
                    RAISE EXCEPTION 'An agreement is decided once.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER partner_agreements_guard BEFORE INSERT OR UPDATE ON partner_agreements
                FOR EACH ROW EXECUTE FUNCTION partner_agreements_guard();

            -- Terms are written with the agreement, while it is requested, and never change.
            CREATE OR REPLACE FUNCTION partner_agreement_terms_guard() RETURNS trigger AS $$
            DECLARE s text; d entitlement_definitions%ROWTYPE;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'Agreement terms never change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                SELECT status INTO s FROM partner_agreements WHERE id = NEW.agreement_id;
                SELECT * INTO d FROM entitlement_definitions WHERE code = NEW.feature;
                IF s <> 'requested' THEN
                    RAISE EXCEPTION 'Terms are set while the agreement is requested.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF d.subject <> 'organisation' OR NEW.value > d.max_value OR (d.kind = 'limit' AND NEW.value <= d.free_value) THEN
                    RAISE EXCEPTION 'A term must be an organisation feature above its free default and at most its limit.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER partner_agreement_terms_guard BEFORE INSERT OR UPDATE ON partner_agreement_terms
                FOR EACH ROW EXECUTE FUNCTION partner_agreement_terms_guard();

            -- A request is decided once; what was asked never changes.
            CREATE OR REPLACE FUNCTION entitlement_requests_guard() RETURNS trigger AS $$
            DECLARE people text[] := ARRAY['asked_by', 'decided_by', 'grant_id'];
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'open' OR NEW.asked_by IS NULL THEN
                        RAISE EXCEPTION 'A request starts open, by a person.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF (to_jsonb(NEW) - people) = (to_jsonb(OLD) - people)
                   AND (NEW.asked_by IS NULL OR NEW.asked_by = OLD.asked_by)
                   AND (NEW.decided_by IS NULL OR NEW.decided_by = OLD.decided_by)
                   AND (NEW.grant_id IS NULL OR NEW.grant_id = OLD.grant_id) THEN
                    RETURN NEW;
                END IF;
                IF OLD.status <> 'open' OR NEW.status = 'open'
                   OR NEW.organisation_id <> OLD.organisation_id OR NEW.feature <> OLD.feature
                   OR NEW.reason <> OLD.reason OR NEW.value_asked IS DISTINCT FROM OLD.value_asked
                   OR NEW.asked_by IS DISTINCT FROM OLD.asked_by OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A request is decided once and never changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.status = 'withdrawn' AND NEW.decided_by IS DISTINCT FROM OLD.asked_by THEN
                    RAISE EXCEPTION 'Only the person who asked withdraws a request.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER entitlement_requests_guard BEFORE INSERT OR UPDATE ON entitlement_requests
                FOR EACH ROW EXECUTE FUNCTION entitlement_requests_guard();

            -- E6: free defaults change only by a migration that lifts this guard for its own statement.
            CREATE OR REPLACE FUNCTION entitlement_definitions_guard() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'The feature catalogue changes only by a migration.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER entitlement_definitions_guard BEFORE INSERT OR UPDATE OR DELETE ON entitlement_definitions
                FOR EACH ROW EXECUTE FUNCTION entitlement_definitions_guard();

            -- Refusals are a record: never changed.
            CREATE OR REPLACE FUNCTION entitlement_refusals_guard() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Refusals are never changed.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER entitlement_refusals_guard BEFORE UPDATE ON entitlement_refusals
                FOR EACH ROW EXECUTE FUNCTION entitlement_refusals_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::table('entitlement_requests', fn (Blueprint $table) => $table->dropForeign(['grant_id']));
        Schema::dropIfExists('entitlement_refusals');
        Schema::dropIfExists('entitlement_grants');
        Schema::dropIfExists('entitlement_requests');
        Schema::dropIfExists('partner_agreement_terms');
        Schema::dropIfExists('partner_agreements');
        Schema::dropIfExists('entitlement_definitions');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS entitlement_grants_insert_guard();
            DROP FUNCTION IF EXISTS entitlement_grants_guard();
            DROP FUNCTION IF EXISTS partner_agreements_guard();
            DROP FUNCTION IF EXISTS partner_agreement_terms_guard();
            DROP FUNCTION IF EXISTS entitlement_requests_guard();
            DROP FUNCTION IF EXISTS entitlement_definitions_guard();
            DROP FUNCTION IF EXISTS entitlement_refusals_guard();
        SQL);
    }
};
