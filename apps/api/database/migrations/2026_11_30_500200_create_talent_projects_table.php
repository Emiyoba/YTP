<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 5.2: projects, portfolios and achievements (M2_PLAN §1d, D-084).
 * No verification columns. Dates are optional; when given they follow the
 * Stage 3 rule (D-048), enforced relative to the current month by the API.
 * The URL is https only and is never fetched by the server.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('title', 150);
            $table->string('role', 100)->nullable();
            $table->string('description', 1000)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('url', 2048)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'position']);
        });

        foreach ([
            "type IN ('academic', 'practical', 'research', 'achievement', 'other')",
            // An end date needs a start date, and cannot precede it.
            'end_date IS NULL OR (start_date IS NOT NULL AND end_date >= start_date)',
            "start_date IS NULL OR start_date >= DATE '1950-01-01'",
            'start_date IS NULL OR EXTRACT(DAY FROM start_date) = 1',
            'end_date IS NULL OR EXTRACT(DAY FROM end_date) = 1',
            'char_length(title) >= 2',
            "url IS NULL OR url LIKE 'https://%'",
        ] as $i => $check) {
            DB::statement("ALTER TABLE talent_projects ADD CONSTRAINT talent_projects_check_{$i} CHECK ({$check})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_projects');
    }
};
