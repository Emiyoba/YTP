<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3.7 (D-102, M3_PLAN §M3.7): employer talent discovery, consented profiles only.
 *  - talent_profile_views: each time a member of an organisation opens a young person's profile
 *    (append-only). The young person sees the organisation's name and the date, never the member;
 *  - talent_invitations: an organisation invites a young person to apply to one of its published
 *    postings. One per posting and person. The young person decides; nothing is shared unless they
 *    apply;
 *  - opportunity_reports.invitation_id: a reported invitation is an organisation report that
 *    carries the invitation, so moderators see what was sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_profile_views', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subject_user_id')->constrained('users')->cascadeOnDelete();
            // Kept for misuse checks; never shown to the young person.
            $table->foreignUuid('viewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['subject_user_id', 'created_at']);
            $table->index(['organisation_id', 'created_at']);
        });

        Schema::create('talent_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('posting_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('message')->nullable();
            $table->string('status', 10)->default('sent');
            $table->timestampTz('responded_at')->nullable();
            $table->timestampsTz();

            $table->unique(['posting_id', 'user_id']);
            $table->index(['user_id', 'created_at']);
            $table->index(['organisation_id', 'created_at']);
        });

        Schema::table('opportunity_reports', function (Blueprint $table) {
            $table->foreignUuid('invitation_id')->nullable()->constrained('talent_invitations')->nullOnDelete();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE talent_invitations
                ADD CONSTRAINT talent_invitations_status_check CHECK (status IN ('sent', 'declined', 'applied')),
                ADD CONSTRAINT talent_invitations_message_check CHECK (message IS NULL OR char_length(message) <= 1000),
                ADD CONSTRAINT talent_invitations_responded_check CHECK ((status = 'sent') = (responded_at IS NULL));

            -- An invitation report is about the organisation as a whole (no posting).
            ALTER TABLE opportunity_reports
                ADD CONSTRAINT opportunity_reports_invitation_check CHECK (invitation_id IS NULL OR posting_id IS NULL);

            -- Profile views are append-only (a deleted viewer account is cleared to empty).
            CREATE OR REPLACE FUNCTION talent_profile_views_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.viewer_id IS NULL AND (to_jsonb(NEW) - 'viewer_id') = (to_jsonb(OLD) - 'viewer_id') THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'Profile views cannot change.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER talent_profile_views_guard BEFORE UPDATE ON talent_profile_views
                FOR EACH ROW EXECUTE FUNCTION talent_profile_views_guard();

            -- An invitation goes to a published, visible posting of the same organisation, from a
            -- verified organisation that is not suspended. Once answered it does not change, and its
            -- content never changes (a deleted inviter account is cleared to empty).
            CREATE OR REPLACE FUNCTION talent_invitations_guard() RETURNS trigger AS $$
            DECLARE
                p record;
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    SELECT po.organisation_id, po.status, po.moderation_status, po.closes_at,
                           o.verification_status, o.verification_expires_at, o.suspended_at
                      INTO p FROM postings po JOIN organisations o ON o.id = po.organisation_id
                     WHERE po.id = NEW.posting_id FOR SHARE OF po;
                    IF p.organisation_id IS DISTINCT FROM NEW.organisation_id THEN
                        RAISE EXCEPTION 'An invitation is for a posting of the same organisation.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF p.status <> 'published' OR p.moderation_status <> 'visible' OR p.closes_at <= now() THEN
                        RAISE EXCEPTION 'Invitations are only for open, published postings.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF p.verification_status <> 'verified' OR p.verification_expires_at <= now() OR p.suspended_at IS NOT NULL THEN
                        RAISE EXCEPTION 'Only a verified organisation can send invitations.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.status <> 'sent' THEN
                        RAISE EXCEPTION 'A new invitation starts as sent.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                IF (to_jsonb(NEW) - ARRAY['status', 'responded_at', 'updated_at', 'invited_by'])
                   IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['status', 'responded_at', 'updated_at', 'invited_by'])
                   OR (NEW.invited_by IS DISTINCT FROM OLD.invited_by AND NEW.invited_by IS NOT NULL) THEN
                    RAISE EXCEPTION 'An invitation cannot be edited.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.status <> OLD.status AND OLD.status <> 'sent' THEN
                    RAISE EXCEPTION 'An answered invitation cannot change.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER talent_invitations_guard BEFORE INSERT OR UPDATE ON talent_invitations
                FOR EACH ROW EXECUTE FUNCTION talent_invitations_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::table('opportunity_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invitation_id');
        });
        Schema::dropIfExists('talent_invitations');
        Schema::dropIfExists('talent_profile_views');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS talent_invitations_guard();
            DROP FUNCTION IF EXISTS talent_profile_views_guard();
        SQL);
    }
};
