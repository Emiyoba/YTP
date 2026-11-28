<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 4.1: skills on a youth profile (M2_PLAN §1b, D-057, D-064, D-069).
 * Each entry is a catalogue skill OR the user's own wording, never both, and
 * is usable immediately (no approval). Self-declared; no verification
 * columns. At most 5 top skills per user (trigger); 50 per user (API).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_skills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('skill_id')->nullable()->constrained('skills')->restrictOnDelete();
            $table->string('custom_name', 80)->nullable();
            $table->string('custom_key', 80)->nullable();
            $table->string('proficiency', 15);
            $table->string('experience', 5)->nullable();
            $table->boolean('is_top')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index('user_id');
        });

        foreach ([
            '(skill_id IS NOT NULL AND custom_name IS NULL AND custom_key IS NULL) OR (skill_id IS NULL AND custom_name IS NOT NULL AND custom_key IS NOT NULL)',
            'custom_name IS NULL OR (char_length(custom_name) >= 2 AND char_length(custom_key) >= 1 AND custom_key = lower(custom_key))',
            "proficiency IN ('beginner', 'intermediate', 'advanced', 'expert')",
            "experience IS NULL OR experience IN ('lt_1', '1_2', '3_5', 'gt_5')",
        ] as $i => $check) {
            DB::statement("ALTER TABLE talent_skills ADD CONSTRAINT talent_skills_check_{$i} CHECK ({$check})");
        }

        DB::statement('CREATE UNIQUE INDEX talent_skills_user_skill_unique ON talent_skills (user_id, skill_id) WHERE skill_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX talent_skills_user_custom_unique ON talent_skills (user_id, custom_key) WHERE custom_key IS NOT NULL');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION talent_skills_top_limit() RETURNS trigger AS $$
            BEGIN
                IF NEW.is_top AND (SELECT count(*) FROM talent_skills WHERE user_id = NEW.user_id AND is_top AND id <> NEW.id) >= 5 THEN
                    RAISE EXCEPTION 'at most 5 top skills per user' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER talent_skills_top_limit BEFORE INSERT OR UPDATE OF is_top ON talent_skills
                FOR EACH ROW EXECUTE FUNCTION talent_skills_top_limit();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_skills');
        DB::unprepared('DROP FUNCTION IF EXISTS talent_skills_top_limit();');
    }
};
