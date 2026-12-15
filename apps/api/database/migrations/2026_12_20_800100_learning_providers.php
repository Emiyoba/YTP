<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M8.2 (M8_1_DESIGN §11, D-214): learning providers, provider history, course categories and the
 * organisation learning keys.
 *  - learning_providers: exactly one owner, an organisation OR an individual trainer (CHECK), each at most
 *    once. Organisations are approved by staff; trainers holding the Training Partner role at once (Z6).
 *  - learning_provider_events: append-only history; the only update allowed clears the actor (a deleted
 *    account); rows go with their provider.
 *  - learning_categories: staff-maintained, seeded with a short neutral list (Z7); made inactive, never deleted.
 *  - organisation_member_permissions: the key CHECK gains learning.manager, learning.instructor and
 *    learning.reporting (§4).
 * Permissions and the learning_reviewer role come from config/rbac.php (RbacSeeder). No address, location or
 * contact column.
 */
return new class extends Migration
{
    private const MENTORSHIP_KEYS = "'mentorship.admin', 'mentorship.coordinator', 'mentorship.programme_manager', 'mentorship.content_manager', 'mentorship.reporting'";

    private const LEARNING_KEYS = "'learning.manager', 'learning.instructor', 'learning.reporting'";

    /** Z7: the seeded category list. */
    public const CATEGORIES = [
        ['digital-skills', 'Digital skills'],
        ['work-readiness', 'Work readiness'],
        ['entrepreneurship', 'Entrepreneurship'],
        ['communication', 'Communication'],
        ['finance-basics', 'Finance basics'],
        ['technical-and-trades', 'Technical and trades'],
        ['wellbeing-at-work', 'Wellbeing at work'],
    ];

    public function up(): void
    {
        Schema::create('learning_providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organisation_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->string('public_name', 120);
            $table->string('about', 1000)->nullable();
            $table->string('status', 10);
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestampsTz();
            $table->index('status');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_providers
                ADD CONSTRAINT learning_providers_one_owner_check CHECK ((organisation_id IS NULL) <> (user_id IS NULL)),
                ADD CONSTRAINT learning_providers_status_check CHECK (status IN ('requested', 'approved', 'refused', 'suspended', 'withdrawn')),
                ADD CONSTRAINT learning_providers_public_name_check CHECK (char_length(btrim(public_name)) BETWEEN 2 AND 120);
        SQL);

        Schema::create('learning_provider_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('learning_provider_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 20);
            $table->string('from_status', 10)->nullable();
            $table->string('to_status', 10)->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestampTz('created_at');
            $table->index(['learning_provider_id', 'created_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE learning_provider_events
                ADD CONSTRAINT learning_provider_events_event_check CHECK (event IN ('requested', 'created', 'updated', 'approved', 'refused', 'suspended', 'reinstated', 'withdrawn', 'rerequested'));

            -- Append-only. The one update allowed clears the actor (a deleted account); rows go with their provider.
            CREATE OR REPLACE FUNCTION learning_provider_events_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.actor_id IS NULL AND (to_jsonb(NEW) - 'actor_id') = (to_jsonb(OLD) - 'actor_id') THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'Learning provider history cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF EXISTS (SELECT 1 FROM learning_providers WHERE id = OLD.learning_provider_id) THEN
                    RAISE EXCEPTION 'Learning provider history is kept while the provider exists.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER learning_provider_events_guard BEFORE UPDATE OR DELETE ON learning_provider_events
                FOR EACH ROW EXECUTE FUNCTION learning_provider_events_guard();
        SQL);

        Schema::create('learning_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 80)->unique();
            $table->string('name', 80)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE organisation_member_permissions DROP CONSTRAINT organisation_member_permissions_key_check');
        DB::statement('ALTER TABLE organisation_member_permissions ADD CONSTRAINT organisation_member_permissions_key_check CHECK (permission IN ('.self::MENTORSHIP_KEYS.', '.self::LEARNING_KEYS.'))');

        $now = now();
        foreach (self::CATEGORIES as $i => [$slug, $name]) {
            DB::table('learning_categories')->insert([
                'id' => (string) Str::uuid(), 'slug' => $slug, 'name' => $name, 'sort_order' => ($i + 1) * 10,
                'active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('organisation_member_permissions')->where('permission', 'like', 'learning.%')->delete();
        DB::statement('ALTER TABLE organisation_member_permissions DROP CONSTRAINT organisation_member_permissions_key_check');
        DB::statement('ALTER TABLE organisation_member_permissions ADD CONSTRAINT organisation_member_permissions_key_check CHECK (permission IN ('.self::MENTORSHIP_KEYS.'))');
        Schema::dropIfExists('learning_categories');
        Schema::dropIfExists('learning_provider_events');
        DB::unprepared('DROP FUNCTION IF EXISTS learning_provider_events_guard();');
        Schema::dropIfExists('learning_providers');
    }
};
