<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 7 checkpoint 7.1: CVs and immutable versions (M2_PLAN §1f, D-033, D-041, D-090, D-094).
 *
 * The database enforces what the API checks:
 * - at most 10 CV series per user (D-090 item 2);
 * - a saved version never changes: every UPDATE and TRUNCATE on cv_versions is refused (D-041);
 * - version numbers are assigned in order by the database and never reused;
 * - an uploaded version needs a clean `cv` document of the same user, and a user has at most
 *   10 uploaded versions in total (D-090 item 3);
 * - the primary CV points only at the user's own version and is cleared, never moved, when that
 *   version is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cvs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 80);
            $table->string('kind', 10);
            $table->string('template', 10)->nullable();
            $table->jsonb('draft')->nullable();
            $table->uuid('pending_document_id')->nullable();
            $table->unsignedInteger('next_version_number')->default(1);
            $table->timestampsTz();

            $table->unique(['id', 'user_id']);
            $table->index(['user_id', 'created_at']);
            $table->foreign(['pending_document_id', 'user_id'])->references(['id', 'user_id'])->on('documents');
        });

        foreach ([
            "kind IN ('built', 'uploaded')",
            "template IS NULL OR template IN ('classic', 'modern')",
            "(kind = 'built' AND template IS NOT NULL AND draft IS NOT NULL AND pending_document_id IS NULL)
                OR (kind = 'uploaded' AND template IS NULL AND draft IS NULL)",
            'next_version_number >= 1',
            'char_length(btrim(title)) BETWEEN 1 AND 80',
        ] as $i => $check) {
            DB::statement("ALTER TABLE cvs ADD CONSTRAINT cvs_check_{$i} CHECK ({$check})");
        }

        Schema::create('cv_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('cv_id');
            $table->uuid('user_id');
            $table->unsignedInteger('version_number');
            $table->json('content'); // json, not jsonb: the exact saved text is kept, so its hash can be re-verified
            $table->char('content_sha256', 64);
            $table->uuid('document_id')->nullable();
            $table->string('source', 12);
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign(['cv_id', 'user_id'])->references(['id', 'user_id'])->on('cvs')->cascadeOnDelete();
            $table->foreign(['document_id', 'user_id'])->references(['id', 'user_id'])->on('documents');
            $table->unique(['cv_id', 'version_number']);
            $table->unique(['id', 'user_id']);
            $table->index('user_id');
        });

        foreach ([
            "source IN ('built', 'refreshed', 'duplicated', 'uploaded')",
            "(source = 'uploaded') = (document_id IS NOT NULL)",
            "content_sha256 ~ '^[0-9a-f]{64}$'",
            'version_number >= 1',
        ] as $i => $check) {
            DB::statement("ALTER TABLE cv_versions ADD CONSTRAINT cv_versions_check_{$i} CHECK ({$check})");
        }

        Schema::create('talent_primary_cv', function (Blueprint $table) {
            $table->uuid('user_id')->primary();
            $table->uuid('cv_version_id');
            $table->timestampTz('updated_at')->useCurrent();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign(['cv_version_id', 'user_id'])->references(['id', 'user_id'])->on('cv_versions')->cascadeOnDelete();
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION cvs_limit_guard() RETURNS trigger AS $$
            BEGIN
                -- Serialise with the user's other inserts, so concurrent creates are counted one at a time.
                PERFORM 1 FROM users WHERE id = NEW.user_id FOR UPDATE;
                IF (SELECT count(*) FROM cvs WHERE user_id = NEW.user_id) >= 10 THEN
                    RAISE EXCEPTION 'A user can have at most 10 CVs (D-090).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER cvs_limit_guard BEFORE INSERT ON cvs
                FOR EACH ROW EXECUTE FUNCTION cvs_limit_guard();

            CREATE OR REPLACE FUNCTION cvs_update_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.id <> OLD.id OR NEW.user_id <> OLD.user_id OR NEW.kind <> OLD.kind THEN
                    RAISE EXCEPTION 'A CV''s owner and kind cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.next_version_number < OLD.next_version_number THEN
                    RAISE EXCEPTION 'CV version numbers are never reused (D-041).' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER cvs_update_guard BEFORE UPDATE ON cvs
                FOR EACH ROW EXECUTE FUNCTION cvs_update_guard();

            CREATE OR REPLACE FUNCTION cv_versions_guard() RETURNS trigger AS $$
            DECLARE
                cv RECORD;
                doc RECORD;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'A saved CV version cannot be changed (D-041).' USING ERRCODE = 'insufficient_privilege';
                END IF;

                SELECT user_id, kind, next_version_number INTO cv FROM cvs WHERE id = NEW.cv_id FOR UPDATE;
                IF NOT FOUND OR cv.user_id <> NEW.user_id THEN
                    RAISE EXCEPTION 'A CV version must belong to the CV''s owner.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.version_number <> cv.next_version_number THEN
                    RAISE EXCEPTION 'CV version % is not the next number (%); numbers are never reused (D-041).', NEW.version_number, cv.next_version_number USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF (cv.kind = 'uploaded') <> (NEW.source = 'uploaded') THEN
                    RAISE EXCEPTION 'Uploaded CVs hold uploaded versions only.' USING ERRCODE = 'insufficient_privilege';
                END IF;

                IF NEW.document_id IS NOT NULL THEN
                    SELECT scan_status, deleted_at, purpose, user_id INTO doc FROM documents WHERE id = NEW.document_id FOR SHARE;
                    IF NOT FOUND OR doc.user_id IS DISTINCT FROM NEW.user_id OR doc.deleted_at IS NOT NULL
                       OR doc.scan_status <> 'clean' OR doc.purpose <> 'cv' THEN
                        RAISE EXCEPTION 'Only a clean CV file of the same user can become a CV version (D-041).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                    IF (SELECT count(*) FROM cv_versions WHERE user_id = NEW.user_id AND source = 'uploaded') >= 10 THEN
                        RAISE EXCEPTION 'A user can have at most 10 uploaded CV versions (D-090).' USING ERRCODE = 'insufficient_privilege';
                    END IF;
                END IF;

                UPDATE cvs SET next_version_number = next_version_number + 1, updated_at = NOW() WHERE id = NEW.cv_id;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER cv_versions_guard BEFORE INSERT OR UPDATE ON cv_versions
                FOR EACH ROW EXECUTE FUNCTION cv_versions_guard();

            CREATE OR REPLACE FUNCTION cv_versions_truncate_guard() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'CV versions cannot be truncated (D-041).' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER cv_versions_truncate_guard BEFORE TRUNCATE ON cv_versions
                FOR EACH STATEMENT EXECUTE FUNCTION cv_versions_truncate_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_primary_cv');
        Schema::dropIfExists('cv_versions');
        Schema::dropIfExists('cvs');
        DB::unprepared('DROP FUNCTION IF EXISTS cvs_limit_guard(); DROP FUNCTION IF EXISTS cvs_update_guard(); DROP FUNCTION IF EXISTS cv_versions_guard(); DROP FUNCTION IF EXISTS cv_versions_truncate_guard();');
    }
};
