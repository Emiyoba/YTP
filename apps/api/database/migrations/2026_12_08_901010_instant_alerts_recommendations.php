<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3.10 (M3_10_PLAN, D-134): alerts straight away and recommended opportunities.
 *  - job_alert_preferences: how often (straight away by default, T3), recommendations in YTP (on by
 *    default) and by email (off until the person turns it on, T6);
 *  - job_alert_deliveries: still one row per person and posting (never twice); now records how it was
 *    found (saved search or profile), how it was sent, whether it was emailed, and whether its email
 *    waits for the next morning because the daily limit was reached (T4);
 *  - employer_notice_preferences: each application straight away (default) or one summary a day;
 *  - opportunity_match_runs: each published posting is matched once, when it becomes public (at
 *    publication, or on its opening date through the five-minute sweep);
 *  - application_email_batches: the hourly email grouping for busy postings (T2): the first application
 *    is emailed at once, later ones in that hour are gathered into one email at the end of the hour.
 * Everything goes with the person's account (and the posting).
 */
return new class extends Migration
{
    private const DELIVERIES_GUARD_BEFORE = <<<'SQL'
        CREATE OR REPLACE FUNCTION job_alert_deliveries_guard() RETURNS trigger AS $$
        BEGIN
            IF NEW.saved_search_id IS NULL AND (to_jsonb(NEW) - 'saved_search_id') = (to_jsonb(OLD) - 'saved_search_id') THEN
                RETURN NEW;
            END IF;
            RAISE EXCEPTION 'Job alert deliveries cannot change.' USING ERRCODE = 'insufficient_privilege';
        END;
        $$ LANGUAGE plpgsql;
        SQL;

    public function up(): void
    {
        Schema::table('job_alert_preferences', function (Blueprint $table) {
            $table->string('frequency', 8)->default('instant');
            $table->boolean('recommendations_enabled')->default(true);
            $table->boolean('recommendations_email')->default(false);
            $table->timestampTz('recommendations_changed_at')->nullable();
        });

        Schema::table('job_alert_deliveries', function (Blueprint $table) {
            $table->string('source', 16)->default('alert');
            $table->string('channel', 8)->default('daily');
            $table->boolean('emailed')->default(false);
            $table->boolean('email_pending')->default(false);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('employer_notice_preferences', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 8);
            $table->timestampsTz();
            $table->primary(['user_id', 'organisation_id']);
        });

        Schema::create('application_email_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('posting_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('window_starts_at');
            $table->timestampTz('window_ends_at');
            $table->integer('applications')->default(0);
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['user_id', 'posting_id', 'window_starts_at'], 'application_email_batches_one_per_hour');
            $table->index(['sent_at', 'window_ends_at']);
        });

        // Which published postings have been matched against alerts and profiles (each once).
        Schema::create('opportunity_match_runs', function (Blueprint $table) {
            $table->foreignUuid('posting_id')->primary()->constrained()->cascadeOnDelete();
            $table->integer('alerted')->default(0);
            $table->integer('recommended')->default(0);
            $table->timestampTz('matched_at')->useCurrent();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE job_alert_preferences
                ADD CONSTRAINT job_alert_preferences_frequency_check CHECK (frequency IN ('instant', 'daily'));
            ALTER TABLE job_alert_deliveries
                ADD CONSTRAINT job_alert_deliveries_source_check CHECK (source IN ('alert', 'recommendation')),
                ADD CONSTRAINT job_alert_deliveries_channel_check CHECK (channel IN ('instant', 'daily')),
                ADD CONSTRAINT job_alert_deliveries_pending_check CHECK (NOT (emailed AND email_pending)),
                -- A saved-search alert names its search when sent; a recommendation never does.
                ADD CONSTRAINT job_alert_deliveries_search_check CHECK (source = 'alert' OR saved_search_id IS NULL);
            ALTER TABLE employer_notice_preferences
                ADD CONSTRAINT employer_notice_preferences_mode_check CHECK (mode IN ('instant', 'daily'));
            ALTER TABLE application_email_batches
                ADD CONSTRAINT application_email_batches_window_check CHECK (window_ends_at > window_starts_at
                    AND window_ends_at <= window_starts_at + interval '2 hours'),
                ADD CONSTRAINT application_email_batches_count_check CHECK (applications BETWEEN 0 AND 100000);

            -- Deliveries are a record. Allowed changes: clearing a deleted saved search, and sending the
            -- email that waited for the next morning (email_pending true → emailed true).
            CREATE OR REPLACE FUNCTION job_alert_deliveries_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.saved_search_id IS NULL AND (to_jsonb(NEW) - 'saved_search_id') = (to_jsonb(OLD) - 'saved_search_id') THEN
                    RETURN NEW;
                END IF;
                IF OLD.email_pending AND NOT NEW.email_pending AND NEW.emailed AND NOT OLD.emailed
                   AND (to_jsonb(NEW) - 'email_pending' - 'emailed') = (to_jsonb(OLD) - 'email_pending' - 'emailed') THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'Job alert deliveries cannot change.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            -- A batch belongs to one person, posting and hour; its count only grows until it is sent,
            -- and it is sent once.
            CREATE OR REPLACE FUNCTION application_email_batches_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.user_id <> OLD.user_id OR NEW.posting_id <> OLD.posting_id
                   OR NEW.window_starts_at <> OLD.window_starts_at OR NEW.window_ends_at <> OLD.window_ends_at
                   OR NEW.created_at <> OLD.created_at
                   OR OLD.sent_at IS NOT NULL
                   OR NEW.applications < OLD.applications THEN
                    RAISE EXCEPTION 'An application email batch only grows until it is sent once.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER application_email_batches_guard BEFORE UPDATE ON application_email_batches
                FOR EACH ROW EXECUTE FUNCTION application_email_batches_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunity_match_runs');
        Schema::dropIfExists('application_email_batches');
        Schema::dropIfExists('employer_notice_preferences');
        DB::unprepared('DROP FUNCTION IF EXISTS application_email_batches_guard();');
        DB::unprepared(self::DELIVERIES_GUARD_BEFORE);
        Schema::table('job_alert_deliveries', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'created_at']);
            $table->dropColumn(['source', 'channel', 'emailed', 'email_pending']);
        });
        Schema::table('job_alert_preferences', function (Blueprint $table) {
            $table->dropColumn(['frequency', 'recommendations_enabled', 'recommendations_email', 'recommendations_changed_at']);
        });
    }
};
