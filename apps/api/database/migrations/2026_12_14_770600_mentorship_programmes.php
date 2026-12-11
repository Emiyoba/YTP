<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M7.7a "Programmes and places" (M7_7_PLAN §4.1, D-179, P1 to P9).
 *  - mentorship_programmes (+ topics): run by an organisation that offers mentorship; lifecycle draft →
 *    published → applications_open → applications_closed → active → completed, or suspended; archived;
 *  - mentorship_programme_managers: the members who manage a programme (P2);
 *  - mentorship_programme_mentors: affiliated mentors who accepted a programme invitation (P6);
 *  - mentorship_programme_applications: one open application per programme and person (P3 to P5);
 *  - mentorship_programme_members: confirmed participants, waiting for a mentor, offered or matched (P5, P9);
 *  - mentorships.programme_id and the new end reasons (P8, P9, §4.4);
 *  - mentorship_profile_views may record an opening from a programme application (K4 pattern);
 *  - mentorship_programme_events: the append-only history of every move.
 * No address, location, contact, date-of-birth or gender column (P6, D-035).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentorship_programmes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('summary', 300);
            $table->string('description', 4000);
            $table->string('objectives', 1000)->nullable();
            $table->jsonb('eligibility')->default('[]');
            $table->string('admission', 12);
            $table->unsignedSmallInteger('places');
            $table->unsignedSmallInteger('per_mentor_limit')->nullable();
            $table->date('applications_open_on');
            $table->date('applications_close_on');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20);
            $table->string('suspended_from', 20)->nullable();
            $table->string('status_note', 500)->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampTz('ending_notice_sent_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['organisation_id', 'status']);
            $table->index(['status', 'applications_open_on']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programmes
                ADD CONSTRAINT mentorship_programmes_status_check CHECK (status IN ('draft', 'published', 'applications_open', 'applications_closed', 'active', 'completed', 'suspended', 'archived')),
                ADD CONSTRAINT mentorship_programmes_suspended_check CHECK ((status = 'suspended') = (suspended_from IS NOT NULL)
                    AND (suspended_from IS NULL OR suspended_from IN ('published', 'applications_open', 'applications_closed', 'active'))),
                ADD CONSTRAINT mentorship_programmes_admission_check CHECK (admission IN ('reviewed', 'first_come')),
                ADD CONSTRAINT mentorship_programmes_places_check CHECK (places BETWEEN 1 AND 500),
                ADD CONSTRAINT mentorship_programmes_per_mentor_check CHECK (per_mentor_limit IS NULL OR per_mentor_limit BETWEEN 1 AND 20),
                ADD CONSTRAINT mentorship_programmes_eligibility_check CHECK (jsonb_typeof(eligibility) = 'array' AND jsonb_array_length(eligibility) <= 8),
                ADD CONSTRAINT mentorship_programmes_dates_check CHECK (applications_close_on >= applications_open_on
                    AND starts_on >= applications_open_on AND ends_on > starts_on AND ends_on <= (starts_on + INTERVAL '18 months')::date);
        SQL);

        Schema::create('mentorship_programme_topics', function (Blueprint $table) {
            $table->foreignUuid('programme_id')->constrained('mentorship_programmes')->cascadeOnDelete();
            $table->foreignUuid('mentor_topic_id')->constrained('mentor_topics')->restrictOnDelete();
            $table->primary(['programme_id', 'mentor_topic_id']);
        });

        Schema::create('mentorship_programme_managers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained('mentorship_programmes')->cascadeOnDelete();
            $table->foreignUuid('organisation_member_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('added_at');
            $table->unique(['programme_id', 'organisation_member_id']);
            $table->index('organisation_member_id');
        });

        Schema::create('mentorship_programme_mentors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained('mentorship_programmes')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10);
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('invited_at');
            $table->timestampTz('responded_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->string('end_reason', 20)->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'status']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programme_mentors
                ADD CONSTRAINT mentorship_programme_mentors_status_check CHECK (status IN ('invited', 'active', 'declined', 'left')),
                ADD CONSTRAINT mentorship_programme_mentors_end_check CHECK ((status = 'left') = (end_reason IS NOT NULL)
                    AND (end_reason IS NULL OR end_reason IN ('by_mentor', 'by_manager', 'affiliation_ended', 'role_removed', 'programme_ended')));
            CREATE UNIQUE INDEX mentorship_programme_mentors_one_open ON mentorship_programme_mentors (programme_id, user_id) WHERE status IN ('invited', 'active');
        SQL);

        Schema::create('mentorship_programme_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained('mentorship_programmes')->cascadeOnDelete();
            $table->foreignUuid('applicant_id')->constrained('users')->cascadeOnDelete();
            $table->string('statement', 2000);
            $table->boolean('eligibility_confirmed');
            $table->boolean('share_talent_profile')->default(false);
            $table->string('status', 10);
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_message', 500)->nullable();
            $table->timestampTz('confirm_by')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index(['applicant_id', 'status']);
            $table->index(['programme_id', 'status']);
            $table->index(['status', 'confirm_by']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programme_applications
                ADD CONSTRAINT mentorship_programme_applications_status_check CHECK (status IN ('submitted', 'accepted', 'declined', 'withdrawn', 'confirmed', 'lapsed', 'cancelled')),
                ADD CONSTRAINT mentorship_programme_applications_eligibility_check CHECK (eligibility_confirmed),
                ADD CONSTRAINT mentorship_programme_applications_accepted_check CHECK (status <> 'accepted' OR confirm_by IS NOT NULL);
            CREATE UNIQUE INDEX mentorship_programme_applications_one_open ON mentorship_programme_applications (programme_id, applicant_id)
                WHERE status IN ('submitted', 'accepted', 'confirmed');
        SQL);

        Schema::create('mentorship_programme_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained('mentorship_programmes')->cascadeOnDelete();
            $table->foreignUuid('application_id')->constrained('mentorship_programme_applications')->cascadeOnDelete();
            $table->foreignUuid('mentee_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20);
            $table->foreignUuid('offered_mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('offered_at')->nullable();
            $table->timestampTz('offer_expires_at')->nullable();
            $table->foreignUuid('mentorship_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('joined_at');
            $table->timestampTz('ended_at')->nullable();
            $table->string('removal_reason', 500)->nullable();
            $table->timestampsTz();
            $table->index(['programme_id', 'status']);
            $table->index(['offered_mentor_id', 'status']);
            $table->index(['status', 'offer_expires_at']);
            $table->index('mentorship_id');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programme_members
                ADD CONSTRAINT mentorship_programme_members_status_check CHECK (status IN ('waiting_for_mentor', 'offered', 'matched', 'left', 'removed', 'completed')),
                ADD CONSTRAINT mentorship_programme_members_offer_check CHECK ((status = 'offered') = (offered_mentor_id IS NOT NULL AND offer_expires_at IS NOT NULL)),
                ADD CONSTRAINT mentorship_programme_members_matched_check CHECK (status <> 'matched' OR mentorship_id IS NOT NULL),
                ADD CONSTRAINT mentorship_programme_members_removed_check CHECK (status <> 'removed' OR removal_reason IS NOT NULL);
            CREATE UNIQUE INDEX mentorship_programme_members_one_open ON mentorship_programme_members (programme_id, mentee_id)
                WHERE status IN ('waiting_for_mentor', 'offered', 'matched');
        SQL);

        Schema::table('mentorships', function (Blueprint $table) {
            $table->foreignUuid('programme_id')->nullable()->after('organisation_id')->constrained('mentorship_programmes')->nullOnDelete();
            $table->index('programme_id');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorships ALTER COLUMN end_reason TYPE varchar(24);
            ALTER TABLE mentorships DROP CONSTRAINT mentorships_end_reason_check;
            ALTER TABLE mentorships ADD CONSTRAINT mentorships_end_reason_check CHECK (end_reason IS NULL OR end_reason IN ('by_mentor', 'by_mentee', 'blocked',
                'role_removed', 'account_deleted', 'programme_completed', 'programme_closed', 'mentor_left_programme', 'removed_from_programme', 'left_programme'));
        SQL);

        // An opening of a shared YTP profile comes from a request (M7.4) or a programme application (M7.7a).
        Schema::table('mentorship_profile_views', function (Blueprint $table) {
            $table->foreignUuid('programme_application_id')->nullable()->after('mentorship_request_id')
                ->constrained('mentorship_programme_applications')->cascadeOnDelete();
            $table->index(['programme_application_id', 'viewed_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_profile_views ALTER COLUMN mentorship_request_id DROP NOT NULL;
            ALTER TABLE mentorship_profile_views ADD CONSTRAINT mentorship_profile_views_source_check
                CHECK ((mentorship_request_id IS NULL) <> (programme_application_id IS NULL));

            CREATE OR REPLACE FUNCTION mentorship_request_log_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF (to_jsonb(NEW) ->> TG_ARGV[0]) IS NULL
                       AND (to_jsonb(NEW) - TG_ARGV[0]) = (to_jsonb(OLD) - TG_ARGV[0]) THEN
                        RETURN NEW;
                    END IF;
                    IF TG_ARGV[0] = 'viewer_id' AND (to_jsonb(NEW) ->> 'organisation_id') IS NULL
                       AND (to_jsonb(NEW) - 'organisation_id') = (to_jsonb(OLD) - 'organisation_id') THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'Mentorship request history cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF EXISTS (SELECT 1 FROM mentorship_requests WHERE id = OLD.mentorship_request_id) THEN
                    RAISE EXCEPTION 'Mentorship request history is kept while the request exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF TG_ARGV[0] = 'viewer_id' AND EXISTS (SELECT 1 FROM mentorship_programme_applications WHERE id = (to_jsonb(OLD) ->> 'programme_application_id')::uuid) THEN
                    RAISE EXCEPTION 'Profile openings are kept while the application exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        Schema::create('mentorship_programme_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('programme_id')->constrained('mentorship_programmes')->cascadeOnDelete();
            $table->string('subject', 12);
            $table->uuid('subject_id');
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('event', 30);
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->index(['programme_id', 'id']);
            $table->index(['subject_id', 'id']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programme_events
                ADD CONSTRAINT mentorship_programme_events_subject_check CHECK (subject IN ('programme', 'application', 'member', 'mentor', 'manager'));

            -- Append-only. The one update allowed clears the actor (a deleted account); rows go with their programme.
            CREATE OR REPLACE FUNCTION mentorship_programme_events_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.actor_id IS NULL AND (to_jsonb(NEW) - 'actor_id') = (to_jsonb(OLD) - 'actor_id') THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'Programme history cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF EXISTS (SELECT 1 FROM mentorship_programmes WHERE id = OLD.programme_id) THEN
                    RAISE EXCEPTION 'Programme history is kept while the programme exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER mentorship_programme_events_guard BEFORE UPDATE OR DELETE ON mentorship_programme_events
                FOR EACH ROW EXECUTE FUNCTION mentorship_programme_events_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('mentorship_programme_events');
        DB::unprepared('DROP FUNCTION IF EXISTS mentorship_programme_events_guard();');

        DB::table('mentorship_profile_views')->whereNotNull('programme_application_id')->delete();
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_profile_views DROP CONSTRAINT mentorship_profile_views_source_check;
            ALTER TABLE mentorship_profile_views ALTER COLUMN mentorship_request_id SET NOT NULL;
        SQL);
        Schema::table('mentorship_profile_views', function (Blueprint $table) {
            $table->dropConstrainedForeignId('programme_application_id');
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION mentorship_request_log_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF (to_jsonb(NEW) ->> TG_ARGV[0]) IS NULL
                       AND (to_jsonb(NEW) - TG_ARGV[0]) = (to_jsonb(OLD) - TG_ARGV[0]) THEN
                        RETURN NEW;
                    END IF;
                    IF TG_ARGV[0] = 'viewer_id' AND (to_jsonb(NEW) ->> 'organisation_id') IS NULL
                       AND (to_jsonb(NEW) - 'organisation_id') = (to_jsonb(OLD) - 'organisation_id') THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'Mentorship request history cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF EXISTS (SELECT 1 FROM mentorship_requests WHERE id = OLD.mentorship_request_id) THEN
                    RAISE EXCEPTION 'Mentorship request history is kept while the request exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        DB::table('mentorships')->whereIn('end_reason', ['programme_completed', 'programme_closed', 'mentor_left_programme', 'removed_from_programme', 'left_programme'])
            ->update(['end_reason' => 'by_mentor']);
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorships DROP CONSTRAINT mentorships_end_reason_check;
            ALTER TABLE mentorships ADD CONSTRAINT mentorships_end_reason_check
                CHECK (end_reason IS NULL OR end_reason IN ('by_mentor', 'by_mentee', 'blocked', 'role_removed', 'account_deleted'));
            ALTER TABLE mentorships ALTER COLUMN end_reason TYPE varchar(20);
        SQL);
        Schema::table('mentorships', function (Blueprint $table) {
            $table->dropConstrainedForeignId('programme_id');
        });

        Schema::dropIfExists('mentorship_programme_members');
        Schema::dropIfExists('mentorship_programme_applications');
        Schema::dropIfExists('mentorship_programme_mentors');
        Schema::dropIfExists('mentorship_programme_managers');
        Schema::dropIfExists('mentorship_programme_topics');
        Schema::dropIfExists('mentorship_programmes');
    }
};
