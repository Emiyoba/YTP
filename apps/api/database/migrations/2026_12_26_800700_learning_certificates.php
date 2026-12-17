<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M8.8 (M8_8_PLAN.md §4.1, D-253): certificates and records of completion.
 *  - learning_certificates: one current certificate per completed enrolment, issued only as the pinned version says
 *    (L2). It stores what it says at issue (L4), so it outlives its course, version and enrolment, whose keys are set
 *    empty when they go. Deleting the holder's account makes it a tombstone with no name (L15).
 *  - Only the allowed moves change a certificate: revoke, restore by an appeal decided by someone else, replace by a
 *    reissue, the appeal itself, the tombstone (L10, L11). It is never deleted.
 *  - learning_certificate_events: append-only history.
 *  - talent_certifications gains a source: a YTP certificate on the profile is `verified`, for that source only; every
 *    other row stays self-declared (L8, D-051).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_certificates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 12);
            $table->string('reference', 20)->unique();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('enrolment_id')->nullable()->constrained('learning_enrolments')->nullOnDelete();
            $table->foreignUuid('course_id')->nullable()->constrained('learning_courses')->nullOnDelete();
            $table->foreignUuid('version_id')->nullable()->constrained('learning_course_versions')->nullOnDelete();
            $table->uuid('replaces_id')->nullable()->unique();
            $table->string('holder_name', 120)->nullable();
            $table->string('course_title', 150);
            $table->unsignedSmallInteger('version_no');
            $table->string('provider_name', 120);
            $table->timestampTz('issued_at');
            $table->string('status', 10)->default('valid');
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignUuid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revocation_reason', 1000)->nullable();
            $table->string('appeal_text', 1000)->nullable();
            $table->timestampTz('appealed_at')->nullable();
            $table->foreignUuid('appeal_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('appeal_decided_at')->nullable();
            $table->string('appeal_outcome', 10)->nullable();
            $table->string('appeal_reason', 1000)->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'issued_at']);
            $table->index('course_id');
        });
        // The reissue chain: added once the primary key exists.
        Schema::table('learning_certificates', function (Blueprint $table) {
            $table->foreign('replaces_id')->references('id')->on('learning_certificates');
        });
        Schema::create('learning_certificate_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('certificate_id')->constrained('learning_certificates');
            $table->string('event', 20);
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 1000)->nullable();
            $table->timestampTz('created_at');
            $table->index(['certificate_id', 'created_at']);
        });
        Schema::table('talent_certifications', function (Blueprint $table) {
            $table->string('source', 12)->default('self');
            $table->foreignUuid('learning_certificate_id')->nullable()->unique()->constrained('learning_certificates');
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_certificates
                ADD CONSTRAINT learning_certificates_kind_check CHECK (kind IN ('certificate', 'record')),
                -- L5: YTP- and 16 characters from 32 without look-alikes (no 0, 1, I, O).
                ADD CONSTRAINT learning_certificates_reference_check CHECK (reference ~ '^YTP-[2-9A-HJ-NP-Z]{16}$'),
                ADD CONSTRAINT learning_certificates_status_check CHECK (status IN ('valid', 'revoked', 'replaced')),
                -- L3: the printed name; L15: only a tombstone has no name, and it has no account either.
                ADD CONSTRAINT learning_certificates_name_check CHECK (
                    holder_name IS NULL OR (char_length(btrim(holder_name)) BETWEEN 2 AND 120 AND holder_name ~ '^[[:alpha:]][[:alpha:] .''’-]*$')),
                ADD CONSTRAINT learning_certificates_tombstone_check CHECK ((holder_name IS NULL) = (user_id IS NULL)),
                ADD CONSTRAINT learning_certificates_revoked_check CHECK (
                    (status <> 'revoked' OR (revoked_at IS NOT NULL AND revocation_reason IS NOT NULL))
                    AND (revocation_reason IS NULL OR char_length(btrim(revocation_reason)) BETWEEN 10 AND 1000)),
                ADD CONSTRAINT learning_certificates_appeal_check CHECK (
                    (appeal_text IS NULL) = (appealed_at IS NULL)
                    AND (appeal_text IS NULL OR char_length(btrim(appeal_text)) BETWEEN 10 AND 1000)
                    AND (appeal_text IS NOT NULL OR appeal_outcome IS NULL)
                    AND (appeal_outcome IS NULL OR appeal_outcome IN ('kept', 'restored'))
                    AND ((appeal_outcome IS NULL) = (appeal_decided_at IS NULL))
                    AND (appeal_outcome IS NULL OR appeal_reason IS NOT NULL)
                    AND (appeal_reason IS NULL OR char_length(btrim(appeal_reason)) BETWEEN 10 AND 1000)
                    AND (appeal_text IS NULL OR revoked_at IS NOT NULL)),
                -- L16: one current certificate per enrolment. Deferred, so a reissue can add the new one before the old
                -- one becomes "replaced" in the same transaction.
                ADD CONSTRAINT learning_certificates_one_current EXCLUDE USING btree (enrolment_id WITH =)
                    WHERE (status <> 'replaced' AND enrolment_id IS NOT NULL) DEFERRABLE INITIALLY DEFERRED;

            ALTER TABLE learning_certificate_events
                ADD CONSTRAINT learning_certificate_events_event_check CHECK (event IN
                    ('issued', 'revoked', 'appealed', 'appeal_kept', 'restored', 'reissued', 'added_to_profile', 'removed_from_profile'));

            -- L2, L4, L10: a new certificate is either issued for a completed enrolment, as its pinned version says and
            -- with the version's own text, or a reissue of a valid one, with the same text and a corrected name.
            CREATE OR REPLACE FUNCTION learning_certificates_issue_guard() RETURNS trigger AS $$
            DECLARE e record; v record; p record; prev record;
            BEGIN
                IF NEW.status <> 'valid' OR NEW.revoked_at IS NOT NULL OR NEW.revoked_by IS NOT NULL OR NEW.revocation_reason IS NOT NULL
                   OR NEW.appeal_text IS NOT NULL OR NEW.appeal_outcome IS NOT NULL OR NEW.holder_name IS NULL OR NEW.user_id IS NULL THEN
                    RAISE EXCEPTION 'A certificate starts valid, named and with no revocation or appeal.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.replaces_id IS NOT NULL THEN
                    SELECT * INTO prev FROM learning_certificates WHERE id = NEW.replaces_id FOR UPDATE;
                    IF NOT FOUND OR prev.status <> 'valid' OR prev.kind <> NEW.kind OR prev.user_id IS DISTINCT FROM NEW.user_id
                       OR prev.enrolment_id IS DISTINCT FROM NEW.enrolment_id OR prev.course_id IS DISTINCT FROM NEW.course_id
                       OR prev.version_id IS DISTINCT FROM NEW.version_id OR prev.course_title <> NEW.course_title
                       OR prev.version_no <> NEW.version_no OR prev.provider_name <> NEW.provider_name THEN
                        RAISE EXCEPTION 'A reissue copies a valid certificate; only the name may change.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                SELECT * INTO e FROM learning_enrolments WHERE id = NEW.enrolment_id;
                IF NOT FOUND OR e.status <> 'completed' OR e.user_id <> NEW.user_id OR e.version_id IS DISTINCT FROM NEW.version_id
                   OR e.course_id IS DISTINCT FROM NEW.course_id THEN
                    RAISE EXCEPTION 'A certificate needs the holder''s completed enrolment.' USING ERRCODE = 'check_violation';
                END IF;
                SELECT * INTO v FROM learning_course_versions WHERE id = e.version_id;
                SELECT lp.public_name INTO p FROM learning_courses c JOIN learning_providers lp ON lp.id = c.provider_id WHERE c.id = e.course_id;
                IF v.issues IS DISTINCT FROM NEW.kind OR v.title <> NEW.course_title OR v.version_no <> NEW.version_no OR p.public_name <> NEW.provider_name THEN
                    RAISE EXCEPTION 'A certificate is what the course version issues, with its own title and provider.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_certificates_issue_guard BEFORE INSERT ON learning_certificates
                FOR EACH ROW EXECUTE FUNCTION learning_certificates_issue_guard();

            -- L4, L10, L11, L15: what may change after issue. A deleted account empties the name with it.
            CREATE OR REPLACE FUNCTION learning_certificates_change_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Certificates are never deleted.' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.user_id IS NOT NULL AND NEW.user_id IS NULL THEN
                    NEW.holder_name := NULL; -- the tombstone (L15)
                END IF;
                IF NEW.id <> OLD.id OR NEW.kind <> OLD.kind OR NEW.reference <> OLD.reference OR NEW.course_title <> OLD.course_title
                   OR NEW.version_no <> OLD.version_no OR NEW.provider_name <> OLD.provider_name OR NEW.issued_at <> OLD.issued_at
                   OR NEW.replaces_id IS DISTINCT FROM OLD.replaces_id
                   OR (NEW.holder_name IS DISTINCT FROM OLD.holder_name AND NEW.holder_name IS NOT NULL)
                   OR (NEW.user_id IS DISTINCT FROM OLD.user_id AND NEW.user_id IS NOT NULL)
                   OR (NEW.enrolment_id IS DISTINCT FROM OLD.enrolment_id AND NEW.enrolment_id IS NOT NULL)
                   OR (NEW.course_id IS DISTINCT FROM OLD.course_id AND NEW.course_id IS NOT NULL)
                   OR (NEW.version_id IS DISTINCT FROM OLD.version_id AND NEW.version_id IS NOT NULL) THEN
                    RAISE EXCEPTION 'A certificate can''t be changed after issue.' USING ERRCODE = 'check_violation';
                END IF;
                -- Revocation details are written only when revoking.
                IF (NEW.revoked_at IS DISTINCT FROM OLD.revoked_at OR NEW.revocation_reason IS DISTINCT FROM OLD.revocation_reason
                    OR (NEW.revoked_by IS DISTINCT FROM OLD.revoked_by AND NEW.revoked_by IS NOT NULL))
                   AND NOT (OLD.status = 'valid' AND NEW.status = 'revoked') THEN
                    RAISE EXCEPTION 'Revocation details are set only when revoking.' USING ERRCODE = 'check_violation';
                END IF;
                -- One appeal (L11): added once while revoked, decided once.
                IF (NEW.appeal_text IS DISTINCT FROM OLD.appeal_text OR NEW.appealed_at IS DISTINCT FROM OLD.appealed_at)
                   AND NOT (OLD.appeal_text IS NULL AND OLD.status = 'revoked' AND NEW.status = 'revoked') THEN
                    RAISE EXCEPTION 'A revocation can be appealed once.' USING ERRCODE = 'check_violation';
                END IF;
                IF (NEW.appeal_outcome IS DISTINCT FROM OLD.appeal_outcome OR NEW.appeal_decided_at IS DISTINCT FROM OLD.appeal_decided_at
                    OR NEW.appeal_reason IS DISTINCT FROM OLD.appeal_reason
                    OR (NEW.appeal_decided_by IS DISTINCT FROM OLD.appeal_decided_by AND NEW.appeal_decided_by IS NOT NULL)) THEN
                    IF OLD.appeal_outcome IS NOT NULL OR OLD.appeal_text IS NULL OR OLD.status <> 'revoked' OR NEW.appeal_decided_by IS NULL THEN
                        RAISE EXCEPTION 'An appeal is decided once.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.appeal_decided_by = OLD.revoked_by THEN
                        RAISE EXCEPTION 'An appeal is decided by a different administrator.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF NEW.status <> OLD.status AND NOT (
                    (OLD.status = 'valid' AND NEW.status = 'revoked')
                    OR (OLD.status = 'revoked' AND NEW.status = 'valid' AND OLD.appeal_outcome IS NULL AND NEW.appeal_outcome = 'restored')
                    OR (OLD.status = 'valid' AND NEW.status = 'replaced' AND EXISTS (SELECT 1 FROM learning_certificates WHERE replaces_id = OLD.id))) THEN
                    RAISE EXCEPTION 'That status change is not allowed.' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.status = 'revoked' AND NEW.status = 'revoked' AND NEW.appeal_outcome IS DISTINCT FROM OLD.appeal_outcome AND NEW.appeal_outcome <> 'kept' THEN
                    RAISE EXCEPTION 'A restored certificate is valid again.' USING ERRCODE = 'check_violation';
                END IF;
                NEW.updated_at := now();
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_certificates_change_guard BEFORE UPDATE OR DELETE ON learning_certificates
                FOR EACH ROW EXECUTE FUNCTION learning_certificates_change_guard();

            -- History is append-only; only an actor's deleted account empties the actor.
            CREATE OR REPLACE FUNCTION learning_certificate_events_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.id = OLD.id AND NEW.certificate_id = OLD.certificate_id AND NEW.event = OLD.event
                   AND NEW.reason IS NOT DISTINCT FROM OLD.reason AND NEW.created_at = OLD.created_at AND NEW.actor_id IS NULL THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'Certificate history can''t be changed.' USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_certificate_events_guard BEFORE UPDATE OR DELETE ON learning_certificate_events
                FOR EACH ROW EXECUTE FUNCTION learning_certificate_events_guard();

            -- L8: a YTP certificate on the profile is verified; every other row stays self-declared (D-051).
            ALTER TABLE talent_certifications
                DROP CONSTRAINT talent_certifications_check_6,
                ADD CONSTRAINT talent_certifications_check_6 CHECK (
                    (source = 'self' AND learning_certificate_id IS NULL
                        AND verification_status = 'self_declared' AND verified_by IS NULL AND verified_at IS NULL AND verification_note IS NULL)
                    OR (source = 'ytp_learning' AND learning_certificate_id IS NOT NULL
                        AND verification_status = 'verified' AND verified_by IS NULL AND verified_at IS NOT NULL AND verification_note IS NULL)),
                ADD CONSTRAINT talent_certifications_source_check CHECK (source IN ('self', 'ytp_learning'));

            -- L8, L9: a YTP row is the holder's own valid certificate; it can be removed, reordered or moved to its
            -- reissue, never edited.
            CREATE OR REPLACE FUNCTION talent_certifications_ytp_guard() RETURNS trigger AS $$
            DECLARE c record;
            BEGIN
                IF TG_OP = 'UPDATE' AND (OLD.source = 'ytp_learning' OR NEW.source = 'ytp_learning') THEN
                    IF NEW.source <> OLD.source OR NEW.user_id <> OLD.user_id OR NEW.name <> OLD.name OR NEW.issuer <> OLD.issuer
                       OR NEW.issued_on IS DISTINCT FROM OLD.issued_on OR NEW.expires_on IS DISTINCT FROM OLD.expires_on
                       OR NEW.credential_url IS DISTINCT FROM OLD.credential_url
                       OR (NEW.credential_id IS DISTINCT FROM OLD.credential_id AND NEW.learning_certificate_id = OLD.learning_certificate_id) THEN
                        RAISE EXCEPTION 'Certificates issued through YTP can''t be edited.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF NEW.source = 'ytp_learning' AND (TG_OP = 'INSERT' OR NEW.learning_certificate_id IS DISTINCT FROM OLD.learning_certificate_id) THEN
                    SELECT * INTO c FROM learning_certificates WHERE id = NEW.learning_certificate_id;
                    IF NOT FOUND OR c.status <> 'valid' OR c.user_id IS DISTINCT FROM NEW.user_id OR c.reference <> NEW.credential_id THEN
                        RAISE EXCEPTION 'Only the holder''s own valid certificate can be on their profile.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER talent_certifications_ytp_guard BEFORE INSERT OR UPDATE ON talent_certifications
                FOR EACH ROW EXECUTE FUNCTION talent_certifications_ytp_guard();
        SQL);
    }

    public function down(): void
    {
        if (DB::table('learning_certificates')->exists() || DB::table('talent_certifications')->where('source', 'ytp_learning')->exists()) {
            throw new RuntimeException('Certificates have been issued; 800700 cannot be rolled back without losing them.');
        }
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS talent_certifications_ytp_guard ON talent_certifications;
            DROP FUNCTION IF EXISTS talent_certifications_ytp_guard();
            ALTER TABLE talent_certifications
                DROP CONSTRAINT talent_certifications_source_check,
                DROP CONSTRAINT talent_certifications_check_6,
                ADD CONSTRAINT talent_certifications_check_6 CHECK (
                    verification_status = 'self_declared' AND verified_by IS NULL AND verified_at IS NULL AND verification_note IS NULL);
        SQL);
        Schema::table('talent_certifications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('learning_certificate_id');
            $table->dropColumn('source');
        });
        Schema::dropIfExists('learning_certificate_events');
        Schema::dropIfExists('learning_certificates');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS learning_certificate_events_guard();
            DROP FUNCTION IF EXISTS learning_certificates_change_guard();
            DROP FUNCTION IF EXISTS learning_certificates_issue_guard();
        SQL);
    }
};
