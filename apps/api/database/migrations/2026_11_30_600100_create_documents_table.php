<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 6 checkpoint 6.2: private documents (M2_PLAN §1e, D-038, D-039, D-088).
 *
 * Every rule PostgreSQL can express is enforced here as well as in the API:
 * - scan states move only forward (clean and infected are final);
 * - infected and deleted documents keep no stored file;
 * - a document is never removed once it may have been scanned (tombstones keep
 *   audit entries resolvable, D-039); only an unstored reservation may be removed;
 * - account deletion leaves a tombstone without the owner, file name or hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // RESTRICT: account deletion must turn documents into tombstones first (D-088 item 9).
            $table->foreignUuid('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('purpose', 20);
            $table->string('original_name', 255)->nullable();
            $table->string('extension', 10);
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64)->nullable();
            $table->string('storage_key', 255)->nullable();
            $table->string('scan_status', 20)->default('pending');
            $table->unsignedSmallInteger('scan_attempts')->default(0);
            $table->timestampTz('scanned_at')->nullable();
            $table->string('scanner_version', 120)->nullable();
            $table->string('threat_name', 200)->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'created_at']);
            $table->unique(['id', 'user_id']);
        });

        DB::statement("CREATE INDEX documents_pending_idx ON documents (updated_at) WHERE scan_status = 'pending' AND deleted_at IS NULL");

        foreach ([
            "purpose IN ('evidence', 'cv')",
            "scan_status IN ('pending', 'clean', 'infected', 'failed')",
            "extension IN ('pdf', 'jpg', 'png')",
            "mime_type IN ('application/pdf', 'image/jpeg', 'image/png')",
            'size_bytes BETWEEN 1 AND 5242880',
            "sha256 IS NULL OR sha256 ~ '^[0-9a-f]{64}$'",
            "(scan_status <> 'infected' AND deleted_at IS NULL) OR storage_key IS NULL",
            "scan_status <> 'clean' OR scanned_at IS NOT NULL",
            'user_id IS NOT NULL OR (deleted_at IS NOT NULL AND original_name IS NULL AND sha256 IS NULL AND storage_key IS NULL)',
            'user_id IS NULL OR (original_name IS NOT NULL AND sha256 IS NOT NULL)',
        ] as $i => $check) {
            DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_check_{$i} CHECK ({$check})");
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION documents_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    -- Only an unstored reservation (never scanned) may be removed; anything
                    -- else stays as a tombstone so audit entries still resolve (D-039).
                    IF OLD.scan_status = 'pending' AND OLD.scan_attempts = 0 AND OLD.deleted_at IS NULL THEN
                        RETURN OLD;
                    END IF;
                    RAISE EXCEPTION 'Documents are kept as tombstones, not deleted (D-039).' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.id <> OLD.id OR NEW.purpose <> OLD.purpose OR NEW.extension <> OLD.extension
                   OR NEW.mime_type <> OLD.mime_type OR NEW.size_bytes <> OLD.size_bytes OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A document''s identity, type and size cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.scan_status <> OLD.scan_status AND NOT (
                    (OLD.scan_status = 'pending' AND NEW.scan_status IN ('clean', 'infected', 'failed'))
                    OR (OLD.scan_status = 'failed' AND NEW.scan_status IN ('pending', 'clean', 'infected'))
                ) THEN
                    RAISE EXCEPTION 'Scan status cannot move from % to % (D-038).', OLD.scan_status, NEW.scan_status USING ERRCODE = 'insufficient_privilege';
                END IF;

                -- A final verdict keeps the record of when, by which scanner version and with what result.
                IF OLD.scan_status IN ('clean', 'infected') AND (NEW.scanned_at IS DISTINCT FROM OLD.scanned_at
                   OR NEW.scanner_version IS DISTINCT FROM OLD.scanner_version OR NEW.threat_name IS DISTINCT FROM OLD.threat_name) THEN
                    RAISE EXCEPTION 'A final scan result cannot change (D-038).' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF OLD.deleted_at IS NOT NULL AND NEW.deleted_at IS DISTINCT FROM OLD.deleted_at THEN
                    RAISE EXCEPTION 'A deleted document cannot be restored.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.storage_key IS DISTINCT FROM OLD.storage_key AND NEW.storage_key IS NOT NULL THEN
                    RAISE EXCEPTION 'A document''s storage key can only be cleared.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                -- The owner, name and hash change only once: cleared together when the account is deleted.
                IF NEW.user_id IS DISTINCT FROM OLD.user_id AND NOT (NEW.user_id IS NULL AND NEW.deleted_at IS NOT NULL) THEN
                    RAISE EXCEPTION 'A document''s owner can only be removed with its tombstone.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF (NEW.original_name IS DISTINCT FROM OLD.original_name OR NEW.sha256 IS DISTINCT FROM OLD.sha256)
                   AND NOT (NEW.user_id IS NULL AND NEW.original_name IS NULL AND NEW.sha256 IS NULL) THEN
                    RAISE EXCEPTION 'A document''s name and hash cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER documents_guard BEFORE UPDATE OR DELETE ON documents
                FOR EACH ROW EXECUTE FUNCTION documents_guard();

            CREATE OR REPLACE FUNCTION documents_truncate_guard() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Documents cannot be truncated (D-039).' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER documents_truncate_guard BEFORE TRUNCATE ON documents
                FOR EACH STATEMENT EXECUTE FUNCTION documents_truncate_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
        DB::unprepared('DROP FUNCTION IF EXISTS documents_guard(); DROP FUNCTION IF EXISTS documents_truncate_guard();');
    }
};
