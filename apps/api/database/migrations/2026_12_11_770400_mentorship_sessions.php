<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M7.5a (M7_5_PLAN §4.1, D-161): working together in a mentorship.
 *  - mentorship_events: append-only history of a mentorship (pause, resume, agreements, end).
 *  - mentorship_agreements: versions of how the pair will work, with the goals they propose (jsonb);
 *    goals become rows in mentorship_goals when a version is accepted. One accepted version at a time.
 *  - mentorship_milestones (+ events): achieved only when the mentee confirms (H23); a trigger refuses
 *    any other path to `achieved`.
 *  - meeting_providers: the allow-list of meeting hosts (L2), seeded with three providers.
 *  - mentor_days_off and mentor_profiles.session_minutes: what bookable free times are made from (L3).
 *  - mentorship_sessions (+ participants, events): online sessions. No address, location or phone
 *    column anywhere (H8). The meeting link is seen only by participants and never written to history.
 * History tables are append-only: the one update allowed clears the person column (a deleted account),
 * and rows go only with their parent.
 */
return new class extends Migration
{
    private const PROVIDERS = [
        ['Google Meet', ['meet.google.com']],
        ['Zoom', ['zoom.us']],
        ['Microsoft Teams', ['teams.microsoft.com', 'teams.live.com']],
    ];

    public function up(): void
    {
        Schema::create('mentorship_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 30);
            $table->string('note', 500)->nullable();
            $table->timestampTz('created_at');
            $table->index(['mentorship_id', 'id']);
        });

        Schema::create('mentorship_agreements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentorship_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('status', 18);
            $table->string('frequency', 12);
            $table->string('communication', 300)->nullable();
            $table->unsignedSmallInteger('expected_months');
            $table->string('ground_rules', 1000);
            $table->jsonb('goals');
            $table->foreignUuid('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('mentor_accepted_at')->nullable();
            $table->timestampTz('mentee_accepted_at')->nullable();
            $table->string('change_request', 500)->nullable();
            $table->timestampsTz();
            $table->unique(['mentorship_id', 'version']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_agreements
                ADD CONSTRAINT mentorship_agreements_status_check CHECK (status IN ('proposed', 'changes_requested', 'accepted', 'superseded', 'withdrawn')),
                ADD CONSTRAINT mentorship_agreements_frequency_check CHECK (frequency IN ('weekly', 'fortnightly', 'monthly')),
                ADD CONSTRAINT mentorship_agreements_months_check CHECK (expected_months IN (1, 3, 6)),
                ADD CONSTRAINT mentorship_agreements_goals_check CHECK (jsonb_typeof(goals) = 'array' AND jsonb_array_length(goals) BETWEEN 1 AND 5),
                ADD CONSTRAINT mentorship_agreements_accepted_check CHECK (status NOT IN ('accepted', 'superseded') OR (mentor_accepted_at IS NOT NULL AND mentee_accepted_at IS NOT NULL));
            CREATE UNIQUE INDEX mentorship_agreements_one_accepted ON mentorship_agreements (mentorship_id) WHERE status = 'accepted';
            CREATE UNIQUE INDEX mentorship_agreements_one_open ON mentorship_agreements (mentorship_id) WHERE status IN ('proposed', 'changes_requested');
        SQL);

        Schema::create('mentorship_goals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('agreement_id')->constrained('mentorship_agreements')->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('description', 500)->nullable();
            $table->string('status', 10)->default('active');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestampsTz();
            $table->index(['mentorship_id', 'status']);
        });
        DB::statement("ALTER TABLE mentorship_goals ADD CONSTRAINT mentorship_goals_status_check CHECK (status IN ('active', 'dropped'))");

        Schema::create('mentorship_milestones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('goal_id')->constrained('mentorship_goals')->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('done_means', 500)->nullable();
            $table->date('due_on')->nullable();
            $table->string('status', 12);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('marked_done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('marked_done_at')->nullable();
            $table->string('done_note', 500)->nullable();
            $table->foreignUuid('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->string('drop_reason', 300)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestampsTz();
            $table->index(['goal_id', 'status']);
            $table->index(['mentorship_id', 'status']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_milestones
                ADD CONSTRAINT mentorship_milestones_status_check CHECK (status IN ('suggested', 'planned', 'in_progress', 'marked_done', 'achieved', 'dropped')),
                ADD CONSTRAINT mentorship_milestones_achieved_check CHECK (status <> 'achieved' OR confirmed_at IS NOT NULL),
                ADD CONSTRAINT mentorship_milestones_dropped_check CHECK (status <> 'dropped' OR drop_reason IS NOT NULL);

            -- H23: a milestone becomes achieved only when the mentorship's mentee confirms it. A row can never
            -- be created achieved, and the move to achieved must name the mentee as the confirming person.
            CREATE OR REPLACE FUNCTION mentorship_milestone_achieved_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.status = 'achieved' AND (TG_OP = 'INSERT' OR OLD.status <> 'achieved') THEN
                    IF TG_OP = 'INSERT' OR NEW.confirmed_by IS NULL OR NEW.confirmed_by IS DISTINCT FROM
                       (SELECT mentee_id FROM mentorships WHERE id = NEW.mentorship_id) THEN
                        RAISE EXCEPTION 'Only the mentee can confirm a milestone as achieved.' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                END IF;
                IF TG_OP = 'UPDATE' AND OLD.status = 'achieved' AND NEW.status <> 'achieved' THEN
                    RAISE EXCEPTION 'An achieved milestone stays achieved.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER mentorship_milestones_achieved_guard BEFORE INSERT OR UPDATE ON mentorship_milestones
                FOR EACH ROW EXECUTE FUNCTION mentorship_milestone_achieved_guard();
        SQL);

        Schema::create('mentorship_milestone_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('milestone_id')->constrained('mentorship_milestones')->cascadeOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 20);
            $table->string('from_status', 12)->nullable();
            $table->string('to_status', 12);
            $table->string('comment', 500)->nullable();
            $table->timestampTz('created_at');
            $table->index(['milestone_id', 'id']);
        });

        Schema::create('meeting_providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 60)->unique();
            $table->jsonb('hosts');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE meeting_providers ADD CONSTRAINT meeting_providers_hosts_check CHECK (jsonb_typeof(hosts) = 'array' AND jsonb_array_length(hosts) BETWEEN 1 AND 10)");

        Schema::table('mentor_profiles', function (Blueprint $table) {
            $table->unsignedSmallInteger('session_minutes')->default(60);
        });
        DB::statement('ALTER TABLE mentor_profiles ADD CONSTRAINT mentor_profiles_session_minutes_check CHECK (session_minutes IN (30, 45, 60))');

        Schema::create('mentor_days_off', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentor_profile_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->timestampTz('created_at');
            $table->unique(['mentor_profile_id', 'day']);
        });

        Schema::create('mentorship_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentorship_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->foreignUuid('organiser_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            $table->string('objectives', 500)->nullable();
            $table->timestampTz('starts_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->timestampTz('ends_at');
            $table->string('status', 22);
            $table->foreignUuid('meeting_provider_id')->nullable()->constrained()->nullOnDelete();
            $table->string('meeting_link', 500)->nullable();
            $table->boolean('booked')->default(false);
            $table->foreignUuid('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('sequence')->default(0);
            $table->timestampTz('reschedule_starts_at')->nullable();
            $table->unsignedSmallInteger('reschedule_duration')->nullable();
            $table->foreignUuid('reschedule_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_kind', 16)->nullable();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 300)->nullable();
            $table->boolean('cancelled_late')->default(false);
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignUuid('outcome_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('outcome_at')->nullable();
            $table->foreignUuid('disputed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('dispute_note', 500)->nullable();
            $table->timestampTz('disputed_at')->nullable();
            $table->timestampsTz();
            $table->index(['mentorship_id', 'starts_at']);
            $table->index(['status', 'starts_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_sessions
                ADD CONSTRAINT mentorship_sessions_kind_check CHECK (kind IN ('one_to_one', 'group')),
                ADD CONSTRAINT mentorship_sessions_one_to_one_check CHECK (kind <> 'one_to_one' OR mentorship_id IS NOT NULL),
                ADD CONSTRAINT mentorship_sessions_status_check CHECK (status IN ('proposed', 'scheduled', 'reschedule_requested', 'completed', 'missed', 'cancelled', 'disputed')),
                ADD CONSTRAINT mentorship_sessions_duration_check CHECK (duration_minutes IN (30, 45, 60, 90)),
                ADD CONSTRAINT mentorship_sessions_times_check CHECK (ends_at > starts_at),
                ADD CONSTRAINT mentorship_sessions_link_check CHECK ((meeting_link IS NULL) = (meeting_provider_id IS NULL) AND (meeting_link IS NULL OR meeting_link LIKE 'https://%')),
                ADD CONSTRAINT mentorship_sessions_reschedule_check CHECK ((status = 'reschedule_requested') = (reschedule_starts_at IS NOT NULL)
                    AND (reschedule_starts_at IS NULL OR reschedule_duration IN (30, 45, 60, 90))),
                ADD CONSTRAINT mentorship_sessions_cancel_check CHECK ((status = 'cancelled') = (cancel_kind IS NOT NULL)
                    AND (cancel_kind IS NULL OR cancel_kind IN ('cancelled', 'declined', 'not_confirmed', 'mentorship_ended')));
            CREATE UNIQUE INDEX mentorship_sessions_organiser_start ON mentorship_sessions (organiser_id, starts_at)
                WHERE status IN ('scheduled', 'reschedule_requested');
        SQL);

        Schema::create('mentorship_session_participants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('mentorship_sessions')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role', 12);
            $table->string('response', 10);
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampsTz();
            $table->unique(['session_id', 'user_id']);
            $table->index('user_id');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_session_participants
                ADD CONSTRAINT mentorship_session_participants_role_check CHECK (role IN ('organiser', 'participant')),
                ADD CONSTRAINT mentorship_session_participants_response_check CHECK (response IN ('invited', 'accepted', 'declined'));
        SQL);

        Schema::create('mentorship_session_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('session_id')->constrained('mentorship_sessions')->cascadeOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 30);
            $table->string('note', 300)->nullable();
            $table->timestampTz('created_at');
            $table->index(['session_id', 'id']);
        });

        // Append-only history: the one update allowed clears the actor (a deleted account, SET NULL); a row
        // may be deleted only once its parent row is gone (cascade).
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION mentorship_history_guard() RETURNS trigger AS $$
            DECLARE parent_exists boolean;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.actor_id IS NULL AND (to_jsonb(NEW) - 'actor_id') = (to_jsonb(OLD) - 'actor_id') THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'Mentorship history cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                EXECUTE format('SELECT EXISTS (SELECT 1 FROM %I WHERE id = $1)', TG_ARGV[0])
                    INTO parent_exists USING (to_jsonb(OLD) ->> TG_ARGV[1])::uuid;
                IF parent_exists THEN
                    RAISE EXCEPTION 'Mentorship history is kept while its record exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER mentorship_events_guard BEFORE UPDATE OR DELETE ON mentorship_events
                FOR EACH ROW EXECUTE FUNCTION mentorship_history_guard('mentorships', 'mentorship_id');
            CREATE TRIGGER mentorship_milestone_events_guard BEFORE UPDATE OR DELETE ON mentorship_milestone_events
                FOR EACH ROW EXECUTE FUNCTION mentorship_history_guard('mentorship_milestones', 'milestone_id');
            CREATE TRIGGER mentorship_session_events_guard BEFORE UPDATE OR DELETE ON mentorship_session_events
                FOR EACH ROW EXECUTE FUNCTION mentorship_history_guard('mentorship_sessions', 'session_id');
        SQL);

        $now = now();
        foreach (self::PROVIDERS as $i => [$name, $hosts]) {
            DB::table('meeting_providers')->insert([
                'id' => (string) Str::uuid(), 'name' => $name, 'hosts' => json_encode($hosts), 'active' => true,
                'position' => ($i + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mentorship_session_events');
        Schema::dropIfExists('mentorship_session_participants');
        Schema::dropIfExists('mentorship_sessions');
        Schema::dropIfExists('mentor_days_off');
        DB::statement('ALTER TABLE mentor_profiles DROP CONSTRAINT IF EXISTS mentor_profiles_session_minutes_check');
        Schema::table('mentor_profiles', function (Blueprint $table) {
            $table->dropColumn('session_minutes');
        });
        Schema::dropIfExists('meeting_providers');
        Schema::dropIfExists('mentorship_milestone_events');
        Schema::dropIfExists('mentorship_milestones');
        Schema::dropIfExists('mentorship_goals');
        Schema::dropIfExists('mentorship_agreements');
        Schema::dropIfExists('mentorship_events');
        DB::unprepared('DROP FUNCTION IF EXISTS mentorship_history_guard(); DROP FUNCTION IF EXISTS mentorship_milestone_achieved_guard();');
    }
};
