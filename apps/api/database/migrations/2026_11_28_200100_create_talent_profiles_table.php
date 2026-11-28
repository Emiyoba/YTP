<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 2: personal talent profile (M2_PLAN §1). One per user, created on
 * first save. Private by default; visibility changes only through the privacy
 * endpoint (D-040). No NRC, date of birth or gender (D-035).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('category', 20);
            $table->string('headline', 120)->nullable();
            $table->text('bio')->nullable();
            $table->foreignUuid('province_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('district_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('town', 100)->nullable();
            $table->string('availability', 20);
            $table->string('availability_note', 200)->nullable();
            $table->jsonb('open_to')->default('[]');
            $table->string('visibility', 20)->default('private');
            $table->timestamps();
        });

        DB::statement("ALTER TABLE talent_profiles ADD CONSTRAINT talent_profiles_category_check CHECK (category IN ('student', 'intern', 'graduate', 'professional'))");
        DB::statement("ALTER TABLE talent_profiles ADD CONSTRAINT talent_profiles_availability_check CHECK (availability IN ('immediately', 'within_1_month', 'within_3_months', 'not_available'))");
        DB::statement("ALTER TABLE talent_profiles ADD CONSTRAINT talent_profiles_visibility_check CHECK (visibility IN ('private', 'discoverable'))");
        DB::statement('ALTER TABLE talent_profiles ADD CONSTRAINT talent_profiles_bio_length CHECK (char_length(bio) <= 2000)');

        Schema::create('talent_profile_industries', function (Blueprint $table) {
            $table->foreignUuid('talent_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('industry_id')->constrained()->restrictOnDelete();
            $table->primary(['talent_profile_id', 'industry_id']);
        });

        Schema::create('talent_career_interests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('talent_profile_id')->constrained()->cascadeOnDelete();
            $table->string('title', 80);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX talent_career_interests_unique ON talent_career_interests (talent_profile_id, lower(title))');
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_career_interests');
        Schema::dropIfExists('talent_profile_industries');
        Schema::dropIfExists('talent_profiles');
    }
};
