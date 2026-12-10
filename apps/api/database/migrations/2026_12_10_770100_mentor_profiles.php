<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M7.2 (M7_1_DESIGN §9, D-146): individual mentor profiles.
 *  - users.time_zone: each account's time zone (H20), default Africa/Lusaka; times are stored in UTC;
 *  - users.mentorship_adult_declared_at: the one-time "I am 18 or over" declaration (H17); no date of
 *    birth is stored (D-035);
 *  - mentor_profiles: one per person, for holders of the Mentor role (D-030, H2). Discoverable only when
 *    published and opted in; capacity 1 to 20 (P10). No address, location, date of birth, NRC or gender
 *    column anywhere (P6, P7);
 *  - mentor_profile_skills / _industries / _languages: links to the existing reference catalogues;
 *  - mentor_topics: a small catalogue maintained by YTP staff (seeded here), and mentor_profile_topics;
 *  - mentor_availability_rules: weekly times in the mentor's own zone; bookable slots come in M7.5.
 * Everything goes with the account (cascade).
 */
return new class extends Migration
{
    private const TOPICS = [
        ['career-planning', 'Career planning', 'Choosing a direction, planning next steps and career changes'],
        ['cv-and-interviews', 'CVs and interviews', 'Applications, CVs, cover letters and interview practice'],
        ['entrepreneurship', 'Entrepreneurship', 'Starting and running a business or social enterprise'],
        ['leadership', 'Leadership', 'Leading people, projects and teams'],
        ['technical-skills', 'Technical skills', 'Growing skills in a technical or professional field'],
        ['further-study', 'Further study', 'Choosing courses, scholarships and returning to study'],
        ['workplace-skills', 'Workplace skills', 'Communication, teamwork and professional conduct at work'],
        ['wellbeing-at-work', 'Wellbeing at work', 'Managing workload, confidence and balance (not counselling)'],
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('time_zone', 64)->default('Africa/Lusaka');
            $table->timestampTz('mentorship_adult_declared_at')->nullable();
        });

        Schema::create('mentor_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('headline', 120)->nullable();
            $table->string('bio', 2000)->nullable();
            $table->string('experience_band', 12)->nullable();
            $table->unsignedSmallInteger('max_active_mentees')->default(3);
            $table->boolean('accepting_mentees')->default(true);
            $table->boolean('discoverable')->default(false);
            $table->string('status', 10)->default('draft');
            $table->string('paused_reason', 20)->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->string('hidden_reason', 500)->nullable();
            $table->timestampsTz();
            $table->index(['status', 'discoverable']);
        });
        DB::statement("ALTER TABLE mentor_profiles ADD CONSTRAINT mentor_profiles_status_check CHECK (status IN ('draft', 'published', 'paused', 'hidden', 'archived'))");
        DB::statement("ALTER TABLE mentor_profiles ADD CONSTRAINT mentor_profiles_experience_check CHECK (experience_band IS NULL OR experience_band IN ('under_2', '2_to_5', '5_to_10', 'over_10'))");
        DB::statement('ALTER TABLE mentor_profiles ADD CONSTRAINT mentor_profiles_capacity_check CHECK (max_active_mentees BETWEEN 1 AND 20)');
        DB::statement("ALTER TABLE mentor_profiles ADD CONSTRAINT mentor_profiles_paused_reason_check CHECK (paused_reason IS NULL OR paused_reason IN ('by_mentor', 'role_removed'))");

        foreach (['skills' => 'skill_id', 'industries' => 'industry_id', 'languages' => 'language_id'] as $table => $column) {
            Schema::create("mentor_profile_{$table}", function (Blueprint $t) use ($table, $column) {
                $t->foreignUuid('mentor_profile_id')->constrained()->cascadeOnDelete();
                $t->foreignUuid($column)->constrained($table)->restrictOnDelete();
                $t->unsignedSmallInteger('position')->default(0);
                $t->primary(['mentor_profile_id', $column]);
            });
        }

        Schema::create('mentor_topics', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 60)->unique();
            $table->string('name', 80)->unique();
            $table->string('description', 300);
            $table->string('status', 10)->default('active');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE mentor_topics ADD CONSTRAINT mentor_topics_status_check CHECK (status IN ('active', 'inactive'))");

        Schema::create('mentor_profile_topics', function (Blueprint $table) {
            $table->foreignUuid('mentor_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('mentor_topic_id')->constrained('mentor_topics')->restrictOnDelete();
            $table->primary(['mentor_profile_id', 'mentor_topic_id']);
        });

        Schema::create('mentor_availability_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mentor_profile_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('weekday');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestampsTz();
            $table->index('mentor_profile_id');
        });
        DB::statement('ALTER TABLE mentor_availability_rules ADD CONSTRAINT mentor_availability_weekday_check CHECK (weekday BETWEEN 1 AND 7)');
        DB::statement('ALTER TABLE mentor_availability_rules ADD CONSTRAINT mentor_availability_times_check CHECK (ends_at > starts_at)');

        $now = now();
        foreach (self::TOPICS as $i => [$slug, $name, $description]) {
            DB::table('mentor_topics')->insert([
                'id' => (string) Str::uuid(), 'slug' => $slug, 'name' => $name, 'description' => $description,
                'status' => 'active', 'sort_order' => ($i + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_availability_rules');
        Schema::dropIfExists('mentor_profile_topics');
        Schema::dropIfExists('mentor_topics');
        Schema::dropIfExists('mentor_profile_languages');
        Schema::dropIfExists('mentor_profile_industries');
        Schema::dropIfExists('mentor_profile_skills');
        Schema::dropIfExists('mentor_profiles');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['time_zone', 'mentorship_adult_declared_at']);
        });
    }
};
