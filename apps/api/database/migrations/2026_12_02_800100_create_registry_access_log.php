<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 8.2 (D-034, D-042, D-091, D-098): the registry access log. One row per registry search,
 * profile access or document access, granted or denied. Append-only (trigger), and like audit_logs
 * it has no foreign keys to users, so entries survive account deletion (D-027; retention still open).
 * A granted access always has a reason category and a reason of 10 to 500 characters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registry_access_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('actor_id');
            $table->string('actor_role', 40)->nullable();
            $table->uuid('subject_user_id')->nullable();
            $table->string('resource_type', 20);
            $table->uuid('resource_id')->nullable();
            $table->string('reason_category', 40)->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('outcome', 10);
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['subject_user_id', 'created_at']);
            $table->index(['actor_id', 'created_at']);
            $table->index('created_at');
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE registry_access_log
                ADD CONSTRAINT registry_access_log_resource_check CHECK (resource_type IN ('search', 'profile', 'document')),
                ADD CONSTRAINT registry_access_log_outcome_check CHECK (outcome IN ('granted', 'denied')),
                ADD CONSTRAINT registry_access_log_category_check CHECK (reason_category IS NULL OR reason_category IN
                    ('verification', 'support_request', 'data_protection_request', 'safeguarding', 'other')),
                ADD CONSTRAINT registry_access_log_reason_check CHECK (outcome = 'denied' OR (
                    reason_category IS NOT NULL AND reason IS NOT NULL AND actor_role IS NOT NULL
                    AND char_length(btrim(reason)) BETWEEN 10 AND 500)),
                ADD CONSTRAINT registry_access_log_subject_check CHECK (outcome = 'denied' OR resource_type = 'search'
                    OR subject_user_id IS NOT NULL),
                ADD CONSTRAINT registry_access_log_document_check CHECK (outcome = 'denied' OR resource_type <> 'document'
                    OR resource_id IS NOT NULL);

            CREATE OR REPLACE FUNCTION registry_access_log_block_changes() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'registry_access_log is append-only (% blocked)', TG_OP;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER registry_access_log_append_only
                BEFORE UPDATE OR DELETE ON registry_access_log
                FOR EACH ROW EXECUTE FUNCTION registry_access_log_block_changes();

            CREATE TRIGGER registry_access_log_no_truncate
                BEFORE TRUNCATE ON registry_access_log
                FOR EACH STATEMENT EXECUTE FUNCTION registry_access_log_block_changes();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('registry_access_log');
        DB::unprepared('DROP FUNCTION IF EXISTS registry_access_log_block_changes()');
    }
};
