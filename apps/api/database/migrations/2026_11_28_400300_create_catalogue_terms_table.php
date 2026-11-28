<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 4.2: catalogue decisions on custom terms (M2_PLAN §1b, D-064,
 * D-069, D-071). Holds NO user identifiers: how many people use a term is
 * counted live from the profile tables and shown only at 3 or more users.
 * A row exists only once a catalogue manager has decided on a term. Nothing
 * here changes a user's profile entry.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalogue_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 10);
            $table->string('term_key', 80);
            $table->string('sample', 80);
            $table->string('status', 10)->default('open');
            $table->foreignUuid('resulting_skill_id')->nullable()->constrained('skills')->restrictOnDelete();
            $table->foreignUuid('resulting_language_id')->nullable()->constrained('languages')->restrictOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['kind', 'term_key']);
            $table->index(['kind', 'status']);
        });

        foreach ([
            "kind IN ('skill', 'language')",
            "status IN ('open', 'added', 'aliased', 'dismissed')",
            "kind = 'skill' OR (resulting_skill_id IS NULL AND status <> 'added')",
            "kind = 'language' OR resulting_language_id IS NULL",
            "status NOT IN ('added', 'aliased') OR resulting_skill_id IS NOT NULL OR resulting_language_id IS NOT NULL",
            'char_length(term_key) >= 1 AND term_key = lower(term_key) AND char_length(sample) >= 1',
        ] as $i => $check) {
            DB::statement("ALTER TABLE catalogue_terms ADD CONSTRAINT catalogue_terms_check_{$i} CHECK ({$check})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogue_terms');
    }
};
