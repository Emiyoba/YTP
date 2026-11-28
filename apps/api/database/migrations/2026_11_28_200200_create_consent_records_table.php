<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 2: append-only consent records (D-040, D-043). No IP address or
 * user agent. A trigger rejects UPDATE, DELETE and TRUNCATE, like audit_logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consent_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // No FK: consent evidence must survive account deletion.
            $table->uuid('user_id')->index();
            $table->string('purpose', 50);
            $table->string('policy_version', 20);
            $table->char('policy_text_sha256', 64);
            $table->string('action', 10);
            $table->string('channel', 10);
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['user_id', 'purpose', 'created_at']);
        });

        DB::statement("ALTER TABLE consent_records ADD CONSTRAINT consent_records_action_check CHECK (action IN ('granted', 'withdrawn'))");
        DB::statement("ALTER TABLE consent_records ADD CONSTRAINT consent_records_channel_check CHECK (channel IN ('web', 'mobile', 'api'))");

        DB::unprepared(<<<'SQL'
            -- OR REPLACE: `migrate:fresh` drops tables but not functions.
            CREATE OR REPLACE FUNCTION consent_records_block_changes() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'consent_records is append-only (% blocked)', TG_OP;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER consent_records_append_only
                BEFORE UPDATE OR DELETE ON consent_records
                FOR EACH ROW EXECUTE FUNCTION consent_records_block_changes();

            CREATE TRIGGER consent_records_no_truncate
                BEFORE TRUNCATE ON consent_records
                FOR EACH STATEMENT EXECUTE FUNCTION consent_records_block_changes();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('consent_records');
        DB::unprepared('DROP FUNCTION IF EXISTS consent_records_block_changes()');
    }
};
