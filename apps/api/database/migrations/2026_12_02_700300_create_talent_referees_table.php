<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 7 checkpoint 7.6: referees (D-096). Optional, at most five per user (API), owner-only.
 * Each referee has a name and at least one way to reach them, and records when the youth confirmed
 * that the referee agreed to their details being shared (third-party personal data).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_referees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('full_name', 120);
            $table->string('job_title', 120)->nullable();
            $table->string('organisation', 150)->nullable();
            $table->string('relationship', 80)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 254)->nullable();
            $table->timestampTz('permission_confirmed_at');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestampsTz();

            $table->index(['user_id', 'position']);
        });

        DB::statement('ALTER TABLE talent_referees ADD CONSTRAINT talent_referees_contact_check CHECK (phone IS NOT NULL OR email IS NOT NULL)');
        DB::statement('ALTER TABLE talent_referees ADD CONSTRAINT talent_referees_name_check CHECK (char_length(btrim(full_name)) >= 2)');
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_referees');
    }
};
