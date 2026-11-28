<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 4.1: languages on a youth profile (M2_PLAN §1b, D-058, D-065,
 * D-069, D-071). A reference language (existing `languages` table, unchanged)
 * OR the user's own wording, never both; usable immediately. Spoken or signed
 * mode, a speaking/signing level, a written level, any number of first
 * languages. At most 15 entries per user in total (API).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_languages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('language_id')->nullable()->constrained('languages')->restrictOnDelete();
            $table->string('custom_name', 60)->nullable();
            $table->string('custom_key', 60)->nullable();
            $table->string('mode', 10)->default('spoken');
            $table->string('level', 15);
            $table->string('written', 15);
            $table->boolean('is_first_language')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'position']);
        });

        foreach ([
            '(language_id IS NOT NULL AND custom_name IS NULL AND custom_key IS NULL) OR (language_id IS NULL AND custom_name IS NOT NULL AND custom_key IS NOT NULL)',
            'custom_name IS NULL OR (char_length(custom_name) >= 2 AND char_length(custom_key) >= 1 AND custom_key = lower(custom_key))',
            "mode IN ('spoken', 'signed')",
            "level IN ('basic', 'intermediate', 'fluent')",
            "written IN ('none', 'basic', 'intermediate', 'fluent')",
        ] as $i => $check) {
            DB::statement("ALTER TABLE talent_languages ADD CONSTRAINT talent_languages_check_{$i} CHECK ({$check})");
        }

        DB::statement('CREATE UNIQUE INDEX talent_languages_user_language_unique ON talent_languages (user_id, language_id) WHERE language_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX talent_languages_user_custom_unique ON talent_languages (user_id, custom_key) WHERE custom_key IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_languages');
    }
};
