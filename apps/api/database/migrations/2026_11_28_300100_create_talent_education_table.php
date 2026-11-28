<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 3: education records (M2_PLAN §1a, D-048, D-051).
 * Every rule that PostgreSQL can express is a CHECK constraint; the API also
 * enforces the rules relative to the current month.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_education', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('level', 30);
            $table->string('institution_name', 150);
            $table->string('qualification', 150);
            $table->string('field_of_study', 120)->nullable();
            $table->foreignUuid('country_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('location', 100)->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 20);
            $table->string('grade', 50)->nullable();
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
            "level IN ('secondary', 'certificate', 'diploma', 'advanced_diploma', 'bachelors', 'honours', 'postgraduate_diploma', 'masters', 'doctorate', 'other')",
            "status IN ('in_progress', 'completed', 'awaiting_results', 'discontinued')",
            // Only "currently studying" may omit the end date.
            "status = 'in_progress' OR end_date IS NOT NULL",
            'end_date IS NULL OR end_date >= start_date',
            "start_date >= DATE '1950-01-01'",
            // Month precision: stored as the first day of the month.
            'EXTRACT(DAY FROM start_date) = 1',
            'end_date IS NULL OR EXTRACT(DAY FROM end_date) = 1',
            'char_length(institution_name) >= 2 AND char_length(qualification) >= 2',
            // Throughout M2 every record is self-declared (D-051).
            "verification_status = 'self_declared' AND verified_by IS NULL AND verified_at IS NULL AND verification_note IS NULL",
        ] as $i => $check) {
            DB::statement("ALTER TABLE talent_education ADD CONSTRAINT talent_education_check_{$i} CHECK ({$check})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_education');
    }
};
