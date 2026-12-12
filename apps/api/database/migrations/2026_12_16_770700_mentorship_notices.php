<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M7.8a "Notices, reminders and preferences" (M7_8_PLAN §4.1, D-189, Q1 to Q6, Q14).
 *  - mentorship_notice_preferences: which mentorship email groups a person turned off (no row: email on);
 *  - mentorship_notice_failures: a mentorship email that still failed after the retries. Person, kind, when,
 *    the error class and, for a session reminder, the session; never the content or an address. Kept 180 days.
 * Inserts no rows and changes no existing row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentorship_notice_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('notice_group', 20);
            $table->boolean('email');
            $table->timestampTz('updated_at');
            $table->unique(['user_id', 'notice_group']);
        });
        DB::statement("ALTER TABLE mentorship_notice_preferences ADD CONSTRAINT mentorship_notice_preferences_group_check
            CHECK (notice_group IN ('requests', 'sessions', 'work', 'materials', 'programmes', 'messages'))");

        Schema::create('mentorship_notice_failures', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 60);
            $table->uuid('subject_id')->nullable();
            $table->string('error', 120);
            $table->timestampTz('failed_at');
            $table->index(['user_id', 'failed_at']);
            $table->index(['subject_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentorship_notice_failures');
        Schema::dropIfExists('mentorship_notice_preferences');
    }
};
