<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 5.1: experience records (M2_PLAN §1d, D-084, D-051).
 * Every rule that PostgreSQL can express is a CHECK constraint; the API also
 * enforces the rules relative to the current month (the Stage 3 rule, D-048).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_experiences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('title', 150);
            $table->string('organisation', 150);
            $table->string('location', 100)->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->boolean('is_current')->default(false);
            $table->string('description', 1000)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('verification_status', 20)->default('self_declared');
            $table->uuid('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('verification_note', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'position']);
        });

        foreach ([
            "type IN ('employment', 'internship', 'attachment', 'volunteering', 'freelancing', 'entrepreneurship', 'leadership', 'community', 'informal')",
            // Only a current role may omit the end date.
            'is_current OR end_date IS NOT NULL',
            'end_date IS NULL OR end_date >= start_date',
            "start_date >= DATE '1950-01-01'",
            // Month precision: stored as the first day of the month.
            'EXTRACT(DAY FROM start_date) = 1',
            'end_date IS NULL OR EXTRACT(DAY FROM end_date) = 1',
            'char_length(title) >= 2 AND char_length(organisation) >= 2',
            // Throughout M2 every record is self-declared (D-051).
            "verification_status = 'self_declared' AND verified_by IS NULL AND verified_at IS NULL AND verification_note IS NULL",
        ] as $i => $check) {
            DB::statement("ALTER TABLE talent_experiences ADD CONSTRAINT talent_experiences_check_{$i} CHECK ({$check})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_experiences');
    }
};
