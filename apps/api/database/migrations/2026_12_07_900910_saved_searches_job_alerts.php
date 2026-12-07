<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3.9.1 (M3_9_PLAN §2A, D-128 J1–J4): saved searches and job alerts.
 *  - saved_searches: a young person's named search (the public search's filters). At most 10 per
 *    person, at most 5 with alerts on (J4). Alerts are off until turned on (J2);
 *  - job_alert_deliveries: each posting alerted to a person, once (J4);
 *  - job_alert_preferences: whether alerts also go by email (J3), and the token of the one-click
 *    unsubscribe link (no sign-in needed).
 * Everything goes with the person's account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_searches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->jsonb('filters')->default('{}');
            $table->boolean('alerts_enabled')->default(false);
            $table->timestampTz('alerts_since')->nullable();
            $table->timestampTz('last_alerted_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'created_at']);
            $table->index('alerts_enabled');
        });

        Schema::create('job_alert_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('posting_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('saved_search_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['user_id', 'posting_id']);
        });

        Schema::create('job_alert_preferences', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('email_enabled')->default(true);
            $table->string('unsubscribe_token', 64)->unique();
            $table->timestampTz('email_changed_at')->nullable();
            $table->timestampsTz();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE saved_searches
                ADD CONSTRAINT saved_searches_name_check CHECK (char_length(btrim(name)) BETWEEN 1 AND 80),
                ADD CONSTRAINT saved_searches_filters_check CHECK (jsonb_typeof(filters) = 'object' AND octet_length(filters::text) <= 2000),
                ADD CONSTRAINT saved_searches_alerts_check CHECK (NOT alerts_enabled OR alerts_since IS NOT NULL);
            ALTER TABLE job_alert_preferences
                ADD CONSTRAINT job_alert_preferences_token_check CHECK (char_length(unsubscribe_token) >= 40);

            -- J4: at most 10 saved searches, at most 5 with alerts, per person (checked under a lock on the person).
            CREATE OR REPLACE FUNCTION saved_searches_limit_guard() RETURNS trigger AS $$
            BEGIN
                PERFORM 1 FROM users WHERE id = NEW.user_id FOR UPDATE;
                IF TG_OP = 'INSERT' AND (SELECT count(*) FROM saved_searches WHERE user_id = NEW.user_id) >= 10 THEN
                    RAISE EXCEPTION 'At most 10 saved searches.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.alerts_enabled AND (TG_OP = 'INSERT' OR NOT OLD.alerts_enabled)
                   AND (SELECT count(*) FROM saved_searches WHERE user_id = NEW.user_id AND alerts_enabled AND id <> NEW.id) >= 5 THEN
                    RAISE EXCEPTION 'At most 5 saved searches with alerts.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'UPDATE' AND (NEW.user_id <> OLD.user_id OR NEW.created_at <> OLD.created_at) THEN
                    RAISE EXCEPTION 'A saved search belongs to one person.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER saved_searches_limit_guard BEFORE INSERT OR UPDATE ON saved_searches
                FOR EACH ROW EXECUTE FUNCTION saved_searches_limit_guard();

            -- Deliveries are a record: never changed (a deleted saved search is cleared from it).
            CREATE OR REPLACE FUNCTION job_alert_deliveries_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.saved_search_id IS NULL AND (to_jsonb(NEW) - 'saved_search_id') = (to_jsonb(OLD) - 'saved_search_id') THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'Job alert deliveries cannot change.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER job_alert_deliveries_guard BEFORE UPDATE ON job_alert_deliveries
                FOR EACH ROW EXECUTE FUNCTION job_alert_deliveries_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('job_alert_preferences');
        Schema::dropIfExists('job_alert_deliveries');
        Schema::dropIfExists('saved_searches');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS saved_searches_limit_guard();
            DROP FUNCTION IF EXISTS job_alert_deliveries_guard();
        SQL);
    }
};
