<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M8.3 (M8_3_PLAN §4.1, D-228): course authoring.
 *  - learning_courses: a course's stable identity (provider, slug fixed at creation, status). Courses go with
 *    their provider; in M8.3 every course is a draft (published courses and R15 come with M8.4 and later).
 *  - learning_course_versions: the course page fields, rights declaration and an edit revision (C7). Every design
 *    §6 state is allowed; M8.3 uses only `draft`. One open (undecided) version per course.
 *  - learning_modules, learning_lessons, learning_items: the structure (R5). Positions are unique per parent and
 *    deferrable, so a reorder is one transaction. A per-kind CHECK fixes which columns each item kind fills.
 *  - learning_course_instructors: assigned organisation members (C10); they go when the member leaves.
 *  - learning_video_hosts: the staff-maintained allow-list (C5, Z4), seeded with YouTube and Vimeo.
 *  - documents: a new purpose `learning` (PDF, JPG, PNG), which an organisation may own as well as
 *    `mentorship`. A trigger keeps an item's file and a version's image with the course's provider.
 * No address, date of birth, NRC or gender column.
 */
return new class extends Migration
{
    public const HOSTS = [
        ['youtube', 'YouTube', ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtube-nocookie.com', 'youtube-nocookie.com']],
        ['vimeo', 'Vimeo', ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com']],
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE documents DROP CONSTRAINT documents_check_0;
            ALTER TABLE documents ADD CONSTRAINT documents_check_0 CHECK (purpose IN ('evidence', 'cv', 'organisation_logo', 'organisation_evidence', 'mentorship', 'learning'));
            ALTER TABLE documents DROP CONSTRAINT documents_check_2;
            ALTER TABLE documents ADD CONSTRAINT documents_check_2 CHECK (
                (purpose IN ('evidence', 'organisation_evidence', 'mentorship', 'learning') AND extension IN ('pdf', 'jpg', 'png'))
                OR (purpose = 'cv' AND extension IN ('pdf', 'docx'))
                OR (purpose = 'organisation_logo' AND extension IN ('jpg', 'png')));
            ALTER TABLE documents DROP CONSTRAINT documents_check_3;
            ALTER TABLE documents ADD CONSTRAINT documents_check_3 CHECK (
                (purpose IN ('evidence', 'organisation_evidence', 'mentorship', 'learning') AND mime_type IN ('application/pdf', 'image/jpeg', 'image/png'))
                OR (purpose = 'cv' AND mime_type IN ('application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'))
                OR (purpose = 'organisation_logo' AND mime_type IN ('image/jpeg', 'image/png')));
            ALTER TABLE documents DROP CONSTRAINT documents_organisation_purpose_check;
            ALTER TABLE documents ADD CONSTRAINT documents_organisation_purpose_check CHECK (organisation_id IS NULL OR purpose IN ('mentorship', 'learning'));
        SQL);

        Schema::create('learning_video_hosts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 20)->nullable()->unique();
            $table->string('name', 60)->unique();
            $table->jsonb('domains');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('learning_courses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('provider_id')->constrained('learning_providers')->cascadeOnDelete();
            $table->string('slug', 140)->unique();
            $table->string('status', 10)->default('active');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index('provider_id');
        });

        Schema::create('learning_course_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained('learning_courses')->cascadeOnDelete();
            $table->unsignedSmallInteger('version_no');
            $table->string('status', 20)->default('draft');
            $table->string('title', 120);
            $table->string('summary', 300)->nullable();
            $table->jsonb('objectives')->default('[]');
            $table->foreignUuid('category_id')->nullable()->constrained('learning_categories')->restrictOnDelete();
            $table->string('level', 12)->nullable();
            $table->string('language', 10)->default('en');
            $table->string('language_other', 60)->nullable();
            $table->decimal('estimated_hours', 5, 1)->nullable();
            $table->string('prerequisites', 1000)->nullable();
            $table->string('issues', 12)->default('none');
            $table->string('access', 12)->default('open');
            $table->foreignUuid('image_document_id')->nullable()->constrained('documents')->restrictOnDelete();
            $table->foreignUuid('rights_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('rights_confirmed_at')->nullable();
            $table->string('third_party_material', 2000)->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['course_id', 'version_no']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_courses
                ADD CONSTRAINT learning_courses_status_check CHECK (status IN ('active', 'withdrawn', 'suspended'));
            ALTER TABLE learning_course_versions
                ADD CONSTRAINT learning_course_versions_status_check CHECK (status IN ('draft', 'submitted', 'in_review', 'changes_requested', 'rejected', 'approved', 'published', 'superseded', 'unpublished')),
                ADD CONSTRAINT learning_course_versions_version_check CHECK (version_no >= 1),
                ADD CONSTRAINT learning_course_versions_title_check CHECK (char_length(btrim(title)) BETWEEN 5 AND 120),
                ADD CONSTRAINT learning_course_versions_summary_check CHECK (summary IS NULL OR char_length(btrim(summary)) BETWEEN 20 AND 300),
                ADD CONSTRAINT learning_course_versions_objectives_check CHECK (jsonb_typeof(objectives) = 'array' AND jsonb_array_length(objectives) <= 8),
                ADD CONSTRAINT learning_course_versions_level_check CHECK (level IS NULL OR level IN ('beginner', 'intermediate', 'advanced')),
                ADD CONSTRAINT learning_course_versions_language_check CHECK (language IN ('en', 'bem', 'nya', 'toi', 'loz', 'kqn', 'lun', 'lue', 'other')),
                ADD CONSTRAINT learning_course_versions_language_other_check CHECK ((language = 'other') = (language_other IS NOT NULL)),
                ADD CONSTRAINT learning_course_versions_hours_check CHECK (estimated_hours IS NULL OR estimated_hours BETWEEN 0.5 AND 200),
                ADD CONSTRAINT learning_course_versions_issues_check CHECK (issues IN ('certificate', 'record', 'none')),
                ADD CONSTRAINT learning_course_versions_access_check CHECK (access IN ('open', 'invitation', 'cohort')),
                ADD CONSTRAINT learning_course_versions_revision_check CHECK (revision >= 1);
            -- One open (not yet decided) version per course.
            CREATE UNIQUE INDEX learning_course_versions_one_open ON learning_course_versions (course_id)
                WHERE status IN ('draft', 'submitted', 'in_review', 'changes_requested');
        SQL);

        Schema::create('learning_modules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('version_id')->constrained('learning_course_versions')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('title', 120);
            $table->string('summary', 500)->nullable();
            $table->timestampsTz();
        });
        Schema::create('learning_lessons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('module_id')->constrained('learning_modules')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('title', 120);
            $table->string('summary', 500)->nullable();
            $table->timestampsTz();
        });
        Schema::create('learning_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('lesson_id')->constrained('learning_lessons')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 8);
            $table->string('title', 120);
            $table->boolean('required')->default(true);
            $table->text('body')->nullable();
            $table->foreignUuid('document_id')->nullable()->constrained('documents')->restrictOnDelete();
            $table->string('file_mode', 8)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->foreignUuid('video_host_id')->nullable()->constrained('learning_video_hosts')->restrictOnDelete();
            $table->string('summary', 2000)->nullable();
            $table->timestampsTz();
            $table->index('document_id');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_modules
                ADD CONSTRAINT learning_modules_title_check CHECK (char_length(btrim(title)) BETWEEN 2 AND 120),
                ADD CONSTRAINT learning_modules_position_unique UNIQUE (version_id, position) DEFERRABLE INITIALLY DEFERRED;
            ALTER TABLE learning_lessons
                ADD CONSTRAINT learning_lessons_title_check CHECK (char_length(btrim(title)) BETWEEN 2 AND 120),
                ADD CONSTRAINT learning_lessons_position_unique UNIQUE (module_id, position) DEFERRABLE INITIALLY DEFERRED;
            ALTER TABLE learning_items
                ADD CONSTRAINT learning_items_title_check CHECK (char_length(btrim(title)) BETWEEN 2 AND 120),
                ADD CONSTRAINT learning_items_position_unique UNIQUE (lesson_id, position) DEFERRABLE INITIALLY DEFERRED,
                ADD CONSTRAINT learning_items_kind_check CHECK (kind IN ('text', 'file', 'video', 'link')),
                ADD CONSTRAINT learning_items_file_mode_check CHECK (file_mode IS NULL OR file_mode IN ('view', 'download')),
                ADD CONSTRAINT learning_items_url_check CHECK (url IS NULL OR url LIKE 'https://%'),
                -- Exactly the columns each kind needs (R5 to R7).
                ADD CONSTRAINT learning_items_shape_check CHECK (
                    (kind = 'text' AND body IS NOT NULL AND char_length(btrim(body)) BETWEEN 1 AND 20000
                        AND document_id IS NULL AND file_mode IS NULL AND url IS NULL AND source_url IS NULL AND video_host_id IS NULL AND summary IS NULL)
                    OR (kind = 'file' AND document_id IS NOT NULL AND file_mode IS NOT NULL
                        AND body IS NULL AND url IS NULL AND source_url IS NULL AND video_host_id IS NULL)
                    OR (kind = 'video' AND url IS NOT NULL AND video_host_id IS NOT NULL AND summary IS NOT NULL AND char_length(btrim(summary)) BETWEEN 20 AND 2000
                        AND body IS NULL AND document_id IS NULL AND file_mode IS NULL)
                    OR (kind = 'link' AND url IS NOT NULL
                        AND body IS NULL AND document_id IS NULL AND file_mode IS NULL AND source_url IS NULL AND video_host_id IS NULL));

            -- A course's files belong to its provider: the trainer, or the organisation (M8_3_PLAN §4.1).
            CREATE OR REPLACE FUNCTION learning_document_owner_ok(doc uuid, version uuid) RETURNS boolean AS $$
                SELECT EXISTS (
                    SELECT 1 FROM documents d
                    JOIN learning_course_versions v ON v.id = version
                    JOIN learning_courses c ON c.id = v.course_id
                    JOIN learning_providers p ON p.id = c.provider_id
                    WHERE d.id = doc AND d.purpose = 'learning'
                      AND ((p.user_id IS NOT NULL AND d.user_id = p.user_id)
                        OR (p.organisation_id IS NOT NULL AND d.organisation_id = p.organisation_id)));
            $$ LANGUAGE sql STABLE;

            CREATE OR REPLACE FUNCTION learning_items_document_guard() RETURNS trigger AS $$
            DECLARE v uuid;
            BEGIN
                IF NEW.document_id IS NULL OR (TG_OP = 'UPDATE' AND NEW.document_id IS NOT DISTINCT FROM OLD.document_id) THEN
                    RETURN NEW;
                END IF;
                SELECT m.version_id INTO v FROM learning_lessons l JOIN learning_modules m ON m.id = l.module_id WHERE l.id = NEW.lesson_id;
                IF NOT learning_document_owner_ok(NEW.document_id, v) THEN
                    RAISE EXCEPTION 'A course file must be a learning document of the course''s provider.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER learning_items_document_guard BEFORE INSERT OR UPDATE ON learning_items
                FOR EACH ROW EXECUTE FUNCTION learning_items_document_guard();

            CREATE OR REPLACE FUNCTION learning_versions_image_guard() RETURNS trigger AS $$
            BEGIN
                IF NEW.image_document_id IS NULL OR (TG_OP = 'UPDATE' AND NEW.image_document_id IS NOT DISTINCT FROM OLD.image_document_id) THEN
                    RETURN NEW;
                END IF;
                IF NOT learning_document_owner_ok(NEW.image_document_id, NEW.id)
                   OR NOT EXISTS (SELECT 1 FROM documents WHERE id = NEW.image_document_id AND extension IN ('jpg', 'png')) THEN
                    RAISE EXCEPTION 'A course image must be a JPG or PNG learning document of the course''s provider.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            -- AFTER, so the version row exists for the ownership join on insert.
            CREATE CONSTRAINT TRIGGER learning_versions_image_guard AFTER INSERT OR UPDATE ON learning_course_versions
                FOR EACH ROW EXECUTE FUNCTION learning_versions_image_guard();
        SQL);

        Schema::create('learning_course_instructors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained('learning_courses')->cascadeOnDelete();
            $table->foreignUuid('organisation_member_id')->constrained('organisation_members')->cascadeOnDelete();
            $table->boolean('show_name')->default(false);
            $table->foreignUuid('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['course_id', 'organisation_member_id']);
        });

        $now = now();
        foreach (self::HOSTS as [$key, $name, $domains]) {
            DB::table('learning_video_hosts')->insert([
                'id' => (string) Str::uuid(), 'key' => $key, 'name' => $name, 'domains' => json_encode($domains),
                'active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Narrowing documents again is refused while learning files exist: they would break its CHECKs.
        if (DB::table('documents')->where('purpose', 'learning')->exists()) {
            throw new RuntimeException('Learning documents exist; 800200 cannot be rolled back while they do.');
        }
        Schema::dropIfExists('learning_course_instructors');
        Schema::dropIfExists('learning_items');
        DB::unprepared('DROP FUNCTION IF EXISTS learning_items_document_guard()');
        Schema::dropIfExists('learning_lessons');
        Schema::dropIfExists('learning_modules');
        Schema::dropIfExists('learning_course_versions');
        DB::unprepared('DROP FUNCTION IF EXISTS learning_versions_image_guard(); DROP FUNCTION IF EXISTS learning_document_owner_ok(uuid, uuid);');
        Schema::dropIfExists('learning_courses');
        Schema::dropIfExists('learning_video_hosts');

        DB::unprepared(<<<'SQL'
            ALTER TABLE documents DROP CONSTRAINT documents_organisation_purpose_check;
            ALTER TABLE documents ADD CONSTRAINT documents_organisation_purpose_check CHECK (organisation_id IS NULL OR purpose = 'mentorship');
            ALTER TABLE documents DROP CONSTRAINT documents_check_3;
            ALTER TABLE documents ADD CONSTRAINT documents_check_3 CHECK (
                (purpose IN ('evidence', 'organisation_evidence', 'mentorship') AND mime_type IN ('application/pdf', 'image/jpeg', 'image/png'))
                OR (purpose = 'cv' AND mime_type IN ('application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'))
                OR (purpose = 'organisation_logo' AND mime_type IN ('image/jpeg', 'image/png')));
            ALTER TABLE documents DROP CONSTRAINT documents_check_2;
            ALTER TABLE documents ADD CONSTRAINT documents_check_2 CHECK (
                (purpose IN ('evidence', 'organisation_evidence', 'mentorship') AND extension IN ('pdf', 'jpg', 'png'))
                OR (purpose = 'cv' AND extension IN ('pdf', 'docx'))
                OR (purpose = 'organisation_logo' AND extension IN ('jpg', 'png')));
            ALTER TABLE documents DROP CONSTRAINT documents_check_0;
            ALTER TABLE documents ADD CONSTRAINT documents_check_0 CHECK (purpose IN ('evidence', 'cv', 'organisation_logo', 'organisation_evidence', 'mentorship'));
        SQL);
    }
};
