<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 4.1: the IAZ skills catalogue (M2_PLAN §1b, D-055, D-056, D-071,
 * D-072). Categories and skills are catalogue data: seeded insert-only, then
 * maintained by catalogue managers. Never deleted once referenced (RESTRICT).
 * Names and aliases are compared by a normalised key that is unique across
 * both tables (triggers below). Skill slugs are immutable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skill_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 60)->unique();
            $table->string('name', 80);
            $table->string('description', 300);
            $table->string('status', 10)->default('active')->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('skills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 80)->unique();
            $table->string('name', 80);
            $table->string('name_key', 80)->unique();
            $table->foreignUuid('skill_category_id')->constrained('skill_categories')->restrictOnDelete();
            $table->string('skill_type', 15);
            $table->string('description', 300)->nullable();
            $table->string('status', 10)->default('active')->index();
            $table->string('source', 15)->default('iaz');
            $table->uuid('replaced_by_skill_id')->nullable();
            // Present for a later, separately approved external mapping (e.g. ESCO); unused in M2 (D-036).
            $table->string('external_scheme', 20)->nullable();
            $table->string('external_code', 100)->nullable();
            $table->string('external_uri', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('skill_category_id');
            $table->unique(['external_scheme', 'external_code']);
        });

        // Self-reference added after the primary key exists.
        Schema::table('skills', function (Blueprint $table) {
            $table->foreign('replaced_by_skill_id')->references('id')->on('skills')->restrictOnDelete();
        });

        Schema::create('skill_aliases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('skill_id')->constrained('skills')->cascadeOnDelete();
            $table->string('alias', 80);
            $table->string('alias_key', 80)->unique();
            $table->timestamps();
        });

        foreach ([
            'skill_categories' => [
                "status IN ('active', 'inactive', 'retired')",
                'char_length(name) >= 2',
            ],
            'skills' => [
                "status IN ('active', 'inactive', 'retired')",
                "skill_type IN ('technical', 'transferable')",
                "source IN ('iaz', 'custom_term', 'external')",
                // Single-character skills ("C", "R") are legitimate catalogue names.
                'char_length(name) >= 1 AND char_length(name_key) >= 1 AND name_key = lower(name_key)',
                "replaced_by_skill_id IS NULL OR (status = 'retired' AND replaced_by_skill_id <> id)",
                '(external_scheme IS NULL) = (external_code IS NULL)',
            ],
            'skill_aliases' => [
                'char_length(alias) >= 1 AND char_length(alias_key) >= 1 AND alias_key = lower(alias_key)',
            ],
        ] as $table => $checks) {
            foreach ($checks as $i => $check) {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_check_{$i} CHECK ({$check})");
            }
        }

        // OR REPLACE: `migrate:fresh` drops tables but not functions.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION skills_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.slug IS DISTINCT FROM OLD.slug THEN
                    RAISE EXCEPTION 'skills.slug is immutable' USING ERRCODE = 'check_violation';
                END IF;
                IF EXISTS (SELECT 1 FROM skill_aliases WHERE alias_key = NEW.name_key) THEN
                    RAISE EXCEPTION 'skill name "%" is already an alias', NEW.name_key USING ERRCODE = 'unique_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE OR REPLACE FUNCTION skill_aliases_guard() RETURNS trigger AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM skills WHERE name_key = NEW.alias_key) THEN
                    RAISE EXCEPTION 'alias "%" is already a skill name', NEW.alias_key USING ERRCODE = 'unique_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER skills_guard BEFORE INSERT OR UPDATE ON skills
                FOR EACH ROW EXECUTE FUNCTION skills_guard();
            CREATE TRIGGER skill_aliases_guard BEFORE INSERT OR UPDATE ON skill_aliases
                FOR EACH ROW EXECUTE FUNCTION skill_aliases_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('skill_aliases');
        Schema::dropIfExists('skills');
        Schema::dropIfExists('skill_categories');
        DB::unprepared('DROP FUNCTION IF EXISTS skills_guard(); DROP FUNCTION IF EXISTS skill_aliases_guard();');
    }
};
