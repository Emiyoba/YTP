<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M2 checkpoint 4.3, P5: database safeguards for two-person redaction (D-081).
 *
 * Only App\Modules\Talent\Moderation\Services\ModerationRedactions sets the
 * transaction-local markers:
 *   ytp.redaction_actor     id of the staff member acting
 *   ytp.redaction_decision  id of the request being decided (decisions only)
 *
 * 1. moderation_redaction_requests_guard (BEFORE INSERT/UPDATE/DELETE, row;
 *    BEFORE TRUNCATE, statement): request lifecycle and eligibility. New
 *    requests start pending and need an eligible requester and a decided,
 *    unredacted appeal they did not submit; pending -> approved | rejected |
 *    cancelled only, with the decision marker; decided requests are final;
 *    no delete or truncate. Exception: a foreign key setting requested_by or
 *    decided_by to NULL because that account was deleted (P4b).
 * 2. moderation_appeals_redaction_guard (BEFORE INSERT/UPDATE, row): the
 *    snapshot can only be removed, all at once, by an approved request for
 *    the same appeal, with the decision marker; redaction is permanent.
 * 3. Constraint triggers, DEFERRABLE INITIALLY DEFERRED (checked at commit,
 *    and forced at the end of every service operation):
 *    - per request: approved <=> its appeal is redacted by it; pending,
 *      rejected and cancelled requests never are (historical requests never
 *      block a later one); matching audit entries exist (action, request id,
 *      non-NULL actor, equal to the actor column while that is not NULL);
 *    - per appeal: a redacted appeal has exactly one approved request, its
 *      own; an unredacted appeal has none.
 * 4. Partial unique indexes: one pending and one approved request per appeal.
 *
 * LIMITS (D-078, D-081): guards against ACCIDENTAL bypasses. Not a security
 * boundary: the application role can set the markers and write its own
 * audit entries; a database owner or superuser can disable or drop triggers.
 * Reads audit_logs only; its append-only triggers are unchanged. No data
 * changes; no columns added. Depends on 2026_11_29_400650 (the corrected
 * decider CHECK), which runs first and is not undone by rolling this back.
 */
return new class extends Migration
{
    public function up(): void
    {
        // OR REPLACE: `migrate:fresh` (ytp_test only, D-073) drops tables but not functions.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION moderation_has_permission(uid uuid, perm text) RETURNS boolean AS $$
                SELECT EXISTS (
                    SELECT 1 FROM users u
                    JOIN role_user ru ON ru.user_id = u.id
                    JOIN permission_role pr ON pr.role_id = ru.role_id
                    JOIN permissions p ON p.id = pr.permission_id
                    WHERE u.id = uid AND u.status = 'active' AND p.slug = perm
                );
            $$ LANGUAGE sql STABLE;

            CREATE OR REPLACE FUNCTION moderation_redaction_audit_exists(req uuid, act text, who uuid) RETURNS boolean AS $$
                -- A NULL actor column (account deleted) never excuses a missing entry:
                -- the entry must exist with a non-NULL actor in every case.
                SELECT EXISTS (
                    SELECT 1 FROM audit_logs
                    WHERE action = act AND subject_id = req AND actor_id IS NOT NULL
                      AND (who IS NULL OR actor_id = who)
                );
            $$ LANGUAGE sql STABLE;

            CREATE OR REPLACE FUNCTION moderation_redaction_requests_guard() RETURNS trigger AS $$
            DECLARE
                actor text := nullif(current_setting('ytp.redaction_actor', true), '');
                decision text := nullif(current_setting('ytp.redaction_decision', true), '');
                appeal moderation_appeals%ROWTYPE;
            BEGIN
                IF TG_OP IN ('DELETE', 'TRUNCATE') THEN
                    RAISE EXCEPTION 'Redaction requests cannot be deleted (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'pending' OR NEW.decided_by IS NOT NULL OR NEW.decided_at IS NOT NULL OR NEW.decision_rationale IS NOT NULL THEN
                        RAISE EXCEPTION 'A redaction request must start pending (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    IF NEW.requested_by IS NULL OR actor IS DISTINCT FROM NEW.requested_by::text THEN
                        RAISE EXCEPTION 'Redaction requests are made only through the redaction service (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    SELECT * INTO appeal FROM moderation_appeals WHERE id = NEW.appeal_id FOR UPDATE;
                    IF NOT FOUND OR appeal.status = 'pending' OR appeal.redacted_at IS NOT NULL THEN
                        RAISE EXCEPTION 'Only a decided, unredacted appeal can be redacted (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    IF appeal.user_id IS NOT DISTINCT FROM NEW.requested_by THEN
                        RAISE EXCEPTION 'Nobody requests redaction of their own appeal (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    IF NOT moderation_has_permission(NEW.requested_by, 'content.moderate') THEN
                        RAISE EXCEPTION 'The requester is not authorised (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    RETURN NEW;
                END IF;

                -- UPDATE. Account deletion (P4b): a foreign key sets requested_by or
                -- decided_by to NULL. Allowed only when nothing else changes and the
                -- account really no longer exists.
                IF ROW(NEW.id, NEW.appeal_id, NEW.redaction_reason, NEW.request_rationale, NEW.requested_at,
                       NEW.status, NEW.decided_at, NEW.decision_rationale, NEW.created_at, NEW.updated_at)
                   IS NOT DISTINCT FROM
                   ROW(OLD.id, OLD.appeal_id, OLD.redaction_reason, OLD.request_rationale, OLD.requested_at,
                       OLD.status, OLD.decided_at, OLD.decision_rationale, OLD.created_at, OLD.updated_at)
                   AND (NEW.requested_by IS DISTINCT FROM OLD.requested_by OR NEW.decided_by IS DISTINCT FROM OLD.decided_by)
                   AND (NEW.requested_by IS NOT DISTINCT FROM OLD.requested_by
                        OR (NEW.requested_by IS NULL AND NOT EXISTS (SELECT 1 FROM users WHERE id = OLD.requested_by)))
                   AND (NEW.decided_by IS NOT DISTINCT FROM OLD.decided_by
                        OR (NEW.decided_by IS NULL AND NOT EXISTS (SELECT 1 FROM users WHERE id = OLD.decided_by))) THEN
                    RETURN NEW;
                END IF;

                IF OLD.status <> 'pending' THEN
                    RAISE EXCEPTION 'A decided redaction request cannot be changed (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.id IS DISTINCT FROM OLD.id OR NEW.appeal_id IS DISTINCT FROM OLD.appeal_id
                   OR NEW.requested_by IS DISTINCT FROM OLD.requested_by OR NEW.redaction_reason IS DISTINCT FROM OLD.redaction_reason
                   OR NEW.request_rationale IS DISTINCT FROM OLD.request_rationale OR NEW.requested_at IS DISTINCT FROM OLD.requested_at
                   OR NEW.created_at IS DISTINCT FROM OLD.created_at THEN
                    RAISE EXCEPTION 'The request itself cannot be changed (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.status = 'pending' THEN
                    IF NEW.decided_by IS NOT NULL OR NEW.decided_at IS NOT NULL OR NEW.decision_rationale IS NOT NULL THEN
                        RAISE EXCEPTION 'A pending request has no decision (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    RETURN NEW;
                END IF;

                -- pending -> approved | rejected | cancelled
                IF decision IS DISTINCT FROM OLD.id::text OR actor IS NULL THEN
                    RAISE EXCEPTION 'Redaction requests are decided only through the redaction service (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                SELECT * INTO appeal FROM moderation_appeals WHERE id = OLD.appeal_id FOR UPDATE;
                IF appeal.redacted_at IS NOT NULL THEN
                    RAISE EXCEPTION 'The appeal is already redacted (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.status = 'cancelled' THEN
                    IF OLD.requested_by IS NULL OR actor IS DISTINCT FROM OLD.requested_by::text THEN
                        RAISE EXCEPTION 'Only the requester can cancel (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    IF NEW.decided_by IS NOT NULL OR NEW.decided_at IS NULL OR NEW.decision_rationale IS NOT NULL THEN
                        RAISE EXCEPTION 'A cancellation records only its time (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    RETURN NEW;
                END IF;

                -- approved | rejected: two-person control
                IF NEW.decided_by IS NULL OR NEW.decided_by::text IS DISTINCT FROM actor THEN
                    RAISE EXCEPTION 'The decider must be the person acting (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.decided_by IS NOT DISTINCT FROM OLD.requested_by THEN
                    RAISE EXCEPTION 'Nobody decides their own redaction request (D-075, D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF appeal.user_id IS NOT DISTINCT FROM NEW.decided_by THEN
                    RAISE EXCEPTION 'Nobody decides a redaction of their own appeal (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.decided_at IS NULL OR NEW.decision_rationale IS NULL OR char_length(btrim(NEW.decision_rationale)) < 10 THEN
                    RAISE EXCEPTION 'A decision needs a time and a rationale (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NOT moderation_has_permission(NEW.decided_by, 'moderation.redaction.approve') THEN
                    RAISE EXCEPTION 'The decider is not authorised (D-077, D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER moderation_redaction_requests_guard
                BEFORE INSERT OR UPDATE OR DELETE ON moderation_redaction_requests
                FOR EACH ROW EXECUTE FUNCTION moderation_redaction_requests_guard();
            CREATE TRIGGER moderation_redaction_requests_no_truncate
                BEFORE TRUNCATE ON moderation_redaction_requests
                FOR EACH STATEMENT EXECUTE FUNCTION moderation_redaction_requests_guard();

            CREATE OR REPLACE FUNCTION moderation_appeals_redaction_guard() RETURNS trigger AS $$
            DECLARE
                decision text := nullif(current_setting('ytp.redaction_decision', true), '');
                req moderation_redaction_requests%ROWTYPE;
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.redacted_at IS NOT NULL OR NEW.redaction_request_id IS NOT NULL THEN
                        RAISE EXCEPTION 'A new appeal cannot start redacted (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    RETURN NEW;
                END IF;
                IF OLD.redacted_at IS NOT NULL OR OLD.redaction_request_id IS NOT NULL THEN
                    RAISE EXCEPTION 'Redaction is permanent (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.redacted_at IS NULL OR NEW.redaction_request_id IS NULL OR NEW.wording IS NOT NULL OR NEW.term_key IS NOT NULL THEN
                    RAISE EXCEPTION 'The wording snapshot is removed only by an approved redaction, all at once (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF decision IS DISTINCT FROM NEW.redaction_request_id::text THEN
                    RAISE EXCEPTION 'Appeals are redacted only through the redaction service (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                SELECT * INTO req FROM moderation_redaction_requests WHERE id = NEW.redaction_request_id FOR UPDATE;
                IF NOT FOUND OR req.appeal_id <> NEW.id OR req.status <> 'approved'
                   OR req.decided_by IS NULL OR req.decided_by IS NOT DISTINCT FROM req.requested_by THEN
                    RAISE EXCEPTION 'Redaction needs an approved request for this appeal (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER moderation_appeals_redaction_insert_guard
                BEFORE INSERT ON moderation_appeals
                FOR EACH ROW EXECUTE FUNCTION moderation_appeals_redaction_guard();
            CREATE TRIGGER moderation_appeals_redaction_update_guard
                BEFORE UPDATE ON moderation_appeals
                FOR EACH ROW
                WHEN (OLD.wording IS DISTINCT FROM NEW.wording OR OLD.term_key IS DISTINCT FROM NEW.term_key
                      OR OLD.redacted_at IS DISTINCT FROM NEW.redacted_at OR OLD.redaction_request_id IS DISTINCT FROM NEW.redaction_request_id)
                EXECUTE FUNCTION moderation_appeals_redaction_guard();

            -- Rule R and the audit requirement, per request (checked at commit; re-reads the current row).
            CREATE OR REPLACE FUNCTION moderation_redaction_requests_consistency() RETURNS trigger AS $$
            DECLARE
                r moderation_redaction_requests%ROWTYPE;
                a moderation_appeals%ROWTYPE;
            BEGIN
                SELECT * INTO r FROM moderation_redaction_requests WHERE id = NEW.id;
                IF NOT FOUND THEN
                    RETURN NULL;
                END IF;
                SELECT * INTO a FROM moderation_appeals WHERE id = r.appeal_id;
                IF r.status = 'approved' THEN
                    IF a.redaction_request_id IS DISTINCT FROM r.id OR a.redacted_at IS NULL THEN
                        RAISE EXCEPTION 'An approved redaction request must redact its appeal (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                ELSE
                    IF a.redaction_request_id IS NOT DISTINCT FROM r.id THEN
                        RAISE EXCEPTION 'Only an approved request can redact an appeal (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    IF r.status = 'pending' AND a.redacted_at IS NOT NULL THEN
                        RAISE EXCEPTION 'A redacted appeal cannot have a pending request (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                END IF;

                IF NOT moderation_redaction_audit_exists(r.id, 'moderation.redaction_requested', r.requested_by)
                   OR (r.status = 'approved' AND NOT moderation_redaction_audit_exists(r.id, 'moderation.redaction_approved', r.decided_by))
                   OR (r.status = 'rejected' AND NOT moderation_redaction_audit_exists(r.id, 'moderation.redaction_rejected', r.decided_by))
                   OR (r.status = 'cancelled' AND NOT moderation_redaction_audit_exists(r.id, 'moderation.redaction_cancelled', r.requested_by)) THEN
                    RAISE EXCEPTION 'Every redaction request and decision needs its audit entry (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql;

            CREATE CONSTRAINT TRIGGER moderation_redaction_requests_consistency
                AFTER INSERT OR UPDATE ON moderation_redaction_requests
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION moderation_redaction_requests_consistency();

            -- Rule P, per appeal whose redaction columns changed.
            CREATE OR REPLACE FUNCTION moderation_appeals_redaction_consistency() RETURNS trigger AS $$
            DECLARE
                a moderation_appeals%ROWTYPE;
                approved integer;
            BEGIN
                SELECT * INTO a FROM moderation_appeals WHERE id = NEW.id;
                IF NOT FOUND THEN
                    RETURN NULL;
                END IF;
                SELECT count(*) INTO approved FROM moderation_redaction_requests WHERE appeal_id = a.id AND status = 'approved';
                IF a.redaction_request_id IS NULL THEN
                    IF approved <> 0 OR a.redacted_at IS NOT NULL THEN
                        RAISE EXCEPTION 'An unredacted appeal has no approved redaction request (D-081).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                ELSIF approved <> 1 OR NOT EXISTS (
                    SELECT 1 FROM moderation_redaction_requests
                    WHERE id = a.redaction_request_id AND appeal_id = a.id AND status = 'approved'
                ) THEN
                    RAISE EXCEPTION 'A redacted appeal has exactly one approved request, its own (D-081).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql;

            CREATE CONSTRAINT TRIGGER moderation_appeals_redaction_consistency
                AFTER UPDATE ON moderation_appeals
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW
                WHEN (OLD.wording IS DISTINCT FROM NEW.wording OR OLD.term_key IS DISTINCT FROM NEW.term_key
                      OR OLD.redacted_at IS DISTINCT FROM NEW.redacted_at OR OLD.redaction_request_id IS DISTINCT FROM NEW.redaction_request_id)
                EXECUTE FUNCTION moderation_appeals_redaction_consistency();

            CREATE UNIQUE INDEX moderation_redaction_one_pending ON moderation_redaction_requests (appeal_id) WHERE status = 'pending';
            CREATE UNIQUE INDEX moderation_redaction_one_approved ON moderation_redaction_requests (appeal_id) WHERE status = 'approved';
        SQL);
    }

    public function down(): void
    {
        // Drops only what this migration adds, so it can always be rolled back. The
        // decider-CHECK correction lives in 2026_11_29_400650 and is kept (D-081 item 10).
        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS moderation_redaction_one_approved;
            DROP INDEX IF EXISTS moderation_redaction_one_pending;
            DROP TRIGGER IF EXISTS moderation_appeals_redaction_consistency ON moderation_appeals;
            DROP TRIGGER IF EXISTS moderation_redaction_requests_consistency ON moderation_redaction_requests;
            DROP TRIGGER IF EXISTS moderation_appeals_redaction_update_guard ON moderation_appeals;
            DROP TRIGGER IF EXISTS moderation_appeals_redaction_insert_guard ON moderation_appeals;
            DROP TRIGGER IF EXISTS moderation_redaction_requests_no_truncate ON moderation_redaction_requests;
            DROP TRIGGER IF EXISTS moderation_redaction_requests_guard ON moderation_redaction_requests;
            DROP FUNCTION IF EXISTS moderation_appeals_redaction_consistency();
            DROP FUNCTION IF EXISTS moderation_redaction_requests_consistency();
            DROP FUNCTION IF EXISTS moderation_appeals_redaction_guard();
            DROP FUNCTION IF EXISTS moderation_redaction_requests_guard();
            DROP FUNCTION IF EXISTS moderation_redaction_audit_exists(uuid, text, uuid);
            DROP FUNCTION IF EXISTS moderation_has_permission(uuid, text);
        SQL);
    }
};
