<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M7.3 (M7_3_PLAN §4.1, D-151): organisational participation in mentorship.
 *  - organisations.mentorship_mode: none, offers (delivers mentorship) or supports (supports it without
 *    delivering it, M7_PLAN §4.3). Shown only for verified, unsuspended organisations (J2, J3);
 *  - organisation_member_permissions: mentorship keys given to individual members, separate from the M3
 *    roles; none implied by membership; removed with the membership (cascade);
 *  - organisation_mentorship_profiles (+ topics, languages): what the organisation offers;
 *  - mentor_affiliations: a mentor linked to an organisation by their own acceptance, WITHOUT membership
 *    (J1): no access to the organisation's workspace. One open or active affiliation per pair.
 * No address, location or contact column (P6). Everything goes with the organisation or the account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->string('mentorship_mode', 10)->default('none');
        });
        DB::statement("ALTER TABLE organisations ADD CONSTRAINT organisations_mentorship_mode_check CHECK (mentorship_mode IN ('none', 'offers', 'supports'))");

        Schema::create('organisation_member_permissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_member_id')->constrained('organisation_members')->cascadeOnDelete();
            $table->string('permission', 40);
            $table->foreignUuid('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('granted_at');
            $table->unique(['organisation_member_id', 'permission']);
        });
        DB::statement("ALTER TABLE organisation_member_permissions ADD CONSTRAINT organisation_member_permissions_key_check CHECK (permission IN ('mentorship.admin', 'mentorship.coordinator', 'mentorship.programme_manager', 'mentorship.content_manager', 'mentorship.reporting'))");

        Schema::create('organisation_mentorship_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('summary', 2000)->nullable();
            $table->string('how_we_mentor', 1000)->nullable();
            $table->string('status', 10)->default('draft');
            $table->string('hidden_reason', 500)->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE organisation_mentorship_profiles ADD CONSTRAINT organisation_mentorship_profiles_status_check CHECK (status IN ('draft', 'published', 'hidden'))");

        Schema::create('organisation_mentorship_profile_topics', function (Blueprint $table) {
            $table->foreignUuid('organisation_mentorship_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('mentor_topic_id')->constrained('mentor_topics')->restrictOnDelete();
            $table->primary(['organisation_mentorship_profile_id', 'mentor_topic_id']);
        });

        Schema::create('organisation_mentorship_profile_languages', function (Blueprint $table) {
            $table->foreignUuid('organisation_mentorship_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('language_id')->constrained('languages')->restrictOnDelete();
            $table->primary(['organisation_mentorship_profile_id', 'language_id']);
        });

        Schema::create('mentor_affiliations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10);
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('invited_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('responded_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->foreignUuid('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('end_reason', 30)->nullable();
            $table->boolean('show_on_profile')->default(true);
            $table->timestampsTz();
            $table->index(['user_id', 'status']);
            $table->index(['organisation_id', 'status']);
        });
        DB::statement("ALTER TABLE mentor_affiliations ADD CONSTRAINT mentor_affiliations_status_check CHECK (status IN ('invited', 'active', 'declined', 'ended', 'expired', 'revoked'))");
        DB::statement("ALTER TABLE mentor_affiliations ADD CONSTRAINT mentor_affiliations_end_reason_check CHECK (end_reason IS NULL OR end_reason IN ('by_mentor', 'by_organisation', 'role_removed'))");
        DB::statement("CREATE UNIQUE INDEX mentor_affiliations_one_open ON mentor_affiliations (organisation_id, user_id) WHERE status IN ('invited', 'active')");
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_affiliations');
        Schema::dropIfExists('organisation_mentorship_profile_languages');
        Schema::dropIfExists('organisation_mentorship_profile_topics');
        Schema::dropIfExists('organisation_mentorship_profiles');
        Schema::dropIfExists('organisation_member_permissions');
        DB::statement('ALTER TABLE organisations DROP CONSTRAINT IF EXISTS organisations_mentorship_mode_check');
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropColumn('mentorship_mode');
        });
    }
};
