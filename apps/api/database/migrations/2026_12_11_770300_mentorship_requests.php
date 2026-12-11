<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M7.4 (M7_4_PLAN §4.1, D-156): discovery and requests.
 *  - mentorship_requests (+ topics): a mentee asks one mentor, or one organisation that offers mentorship;
 *    a coordinator offers an organisation request to one affiliated mentor (K2). One waiting request per
 *    mentee and mentor, and per mentee and organisation;
 *  - mentorship_request_events: the request's append-only history;
 *  - mentorships: the relationship an accepted request starts (K1). M7.4 uses active, completed and
 *    cancelled; M7.5 adds to it. One active or paused mentorship per pair; mentor and mentee differ;
 *  - mentorship_profile_views: openings of a talent profile the mentee chose to share (K4);
 *  - mentorship_blocks: one person blocks another (K5);
 *  - the person limit `mentorship.requests`, 10 a month free (K3), in the entitlements catalogue.
 * No address, location, contact, date-of-birth or gender column (P6, D-035).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentorship_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentee_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('organisation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('offered_mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10);
            $table->string('objectives', 1000);
            $table->string('message', 1000)->nullable();
            $table->string('background', 500)->nullable();
            $table->string('frequency', 12);
            $table->unsignedSmallInteger('duration_months');
            $table->boolean('share_talent_profile')->default(false);
            $table->timestampTz('expires_at');
            $table->timestampTz('offered_at')->nullable();
            $table->timestampTz('responded_at')->nullable();
            $table->string('decline_message', 500)->nullable();
            $table->string('cancel_reason', 20)->nullable();
            $table->timestampsTz();
            $table->index(['mentee_id', 'status']);
            $table->index(['mentor_id', 'status']);
            $table->index(['organisation_id', 'status']);
            $table->index(['offered_mentor_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_requests
                ADD CONSTRAINT mentorship_requests_status_check CHECK (status IN ('pending', 'offered', 'accepted', 'declined', 'withdrawn', 'expired', 'cancelled')),
                ADD CONSTRAINT mentorship_requests_target_check CHECK (NOT (mentor_id IS NOT NULL AND organisation_id IS NOT NULL)
                    AND (status NOT IN ('pending', 'offered') OR (mentor_id IS NULL) <> (organisation_id IS NULL))),
                ADD CONSTRAINT mentorship_requests_self_check CHECK (mentor_id IS NULL OR mentor_id <> mentee_id),
                ADD CONSTRAINT mentorship_requests_offer_check CHECK (status <> 'offered' OR (organisation_id IS NOT NULL AND offered_mentor_id IS NOT NULL)),
                ADD CONSTRAINT mentorship_requests_frequency_check CHECK (frequency IN ('weekly', 'fortnightly', 'monthly')),
                ADD CONSTRAINT mentorship_requests_duration_check CHECK (duration_months IN (1, 3, 6)),
                ADD CONSTRAINT mentorship_requests_cancel_reason_check CHECK (cancel_reason IS NULL OR cancel_reason IN ('blocked', 'role_removed', 'account_changed'));
            CREATE UNIQUE INDEX mentorship_requests_one_waiting_mentor ON mentorship_requests (mentee_id, mentor_id)
                WHERE status = 'pending' AND mentor_id IS NOT NULL;
            CREATE UNIQUE INDEX mentorship_requests_one_waiting_organisation ON mentorship_requests (mentee_id, organisation_id)
                WHERE status IN ('pending', 'offered') AND organisation_id IS NOT NULL;
        SQL);

        Schema::create('mentorship_request_topics', function (Blueprint $table) {
            $table->foreignUuid('mentorship_request_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('mentor_topic_id')->constrained('mentor_topics')->restrictOnDelete();
            $table->primary(['mentorship_request_id', 'mentor_topic_id']);
        });

        Schema::create('mentorship_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('mentorship_request_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 10)->nullable();
            $table->string('to_status', 10);
            $table->string('event', 30);
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->index(['mentorship_request_id', 'id']);
        });

        Schema::create('mentorships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('mentee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('organisation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('request_id')->nullable()->constrained('mentorship_requests')->nullOnDelete();
            $table->string('status', 12);
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
            $table->foreignUuid('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('end_reason', 20)->nullable();
            $table->string('end_note', 500)->nullable();
            $table->timestampsTz();
            $table->index(['mentor_id', 'status']);
            $table->index(['mentee_id', 'status']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorships
                ADD CONSTRAINT mentorships_status_check CHECK (status IN ('active', 'paused', 'completed', 'cancelled', 'terminated', 'suspended')),
                ADD CONSTRAINT mentorships_people_check CHECK (mentor_id IS NULL OR mentee_id IS NULL OR mentor_id <> mentee_id),
                ADD CONSTRAINT mentorships_open_people_check CHECK (status NOT IN ('active', 'paused') OR (mentor_id IS NOT NULL AND mentee_id IS NOT NULL)),
                ADD CONSTRAINT mentorships_end_reason_check CHECK (end_reason IS NULL OR end_reason IN ('by_mentor', 'by_mentee', 'blocked', 'role_removed', 'account_deleted'));
            CREATE UNIQUE INDEX mentorships_one_open_per_pair ON mentorships (mentor_id, mentee_id) WHERE status IN ('active', 'paused');
        SQL);

        Schema::create('mentorship_profile_views', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('mentorship_request_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('viewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('organisation_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('viewed_at');
            $table->index(['mentorship_request_id', 'viewed_at']);
        });

        Schema::create('mentorship_blocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['blocker_id', 'blocked_id']);
            $table->index('blocked_id');
        });
        DB::statement('ALTER TABLE mentorship_blocks ADD CONSTRAINT mentorship_blocks_self_check CHECK (blocker_id <> blocked_id)');

        // History and the view log are append-only. The one update allowed clears the person column named
        // by the trigger argument (a deleted account, foreign key SET NULL); rows go with their request.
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

            CREATE TRIGGER mentorship_request_events_guard BEFORE UPDATE OR DELETE ON mentorship_request_events
                FOR EACH ROW EXECUTE FUNCTION mentorship_request_log_guard('actor_id');
            CREATE TRIGGER mentorship_profile_views_guard BEFORE UPDATE OR DELETE ON mentorship_profile_views
                FOR EACH ROW EXECUTE FUNCTION mentorship_request_log_guard('viewer_id');
        SQL);

        // K3: the monthly request limit, through the entitlements service (D-139). The catalogue changes only
        // by a migration that lifts its guard for its own statement (E6).
        DB::statement('ALTER TABLE entitlement_definitions DISABLE TRIGGER entitlement_definitions_guard');
        DB::table('entitlement_definitions')->insert([
            'code' => 'mentorship.requests', 'name' => 'Mentorship requests',
            'description' => 'How many mentorship requests a person may send in a month.',
            'kind' => 'limit', 'subject' => 'person', 'free_value' => 10, 'period' => 'month',
            'max_value' => 50, 'unit' => 'requests', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::statement('ALTER TABLE entitlement_definitions ENABLE TRIGGER entitlement_definitions_guard');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE entitlement_definitions DISABLE TRIGGER entitlement_definitions_guard');
        DB::table('entitlement_definitions')->where('code', 'mentorship.requests')->delete();
        DB::statement('ALTER TABLE entitlement_definitions ENABLE TRIGGER entitlement_definitions_guard');

        Schema::dropIfExists('mentorship_blocks');
        Schema::dropIfExists('mentorship_profile_views');
        Schema::dropIfExists('mentorships');
        Schema::dropIfExists('mentorship_request_events');
        Schema::dropIfExists('mentorship_request_topics');
        Schema::dropIfExists('mentorship_requests');
        DB::unprepared('DROP FUNCTION IF EXISTS mentorship_request_log_guard();');
    }
};
