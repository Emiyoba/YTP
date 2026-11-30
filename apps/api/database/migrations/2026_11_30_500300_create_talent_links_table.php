<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 5.3: profile links (M2_PLAN §1d, D-084). https only; the server
 * never fetches them. No verification columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('label', 80);
            $table->string('url', 2048);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'position']);
        });

        foreach ([
            "kind IN ('portfolio', 'linkedin', 'github', 'website', 'other')",
            "url LIKE 'https://%'",
            'char_length(label) >= 2',
        ] as $i => $check) {
            DB::statement("ALTER TABLE talent_links ADD CONSTRAINT talent_links_check_{$i} CHECK ({$check})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_links');
    }
};
