<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M7.7b "Running a programme" (M7_7_PLAN §4.1, §4.3, D-179, P10 to P14).
 *  - mentorship_programme_resources: an organisation module or material attached to a programme (exactly one);
 *    each programme mentorship receives it as an M7.6 assignment or share marked with the resource, so a
 *    removal withdraws them together (`resource_removed`).
 *  - mentorship_sessions: kind `programme`, for a programme and never a mentorship; `programme_ended` cancels.
 *  - mentorship_programme_milestone_templates; mentorship_milestones.template_id records an adoption.
 *  - mentorship_programme_supporters and mentorship_programme_contributions (links only, reviewed);
 *    mentorship_materials.contributed_by_organisation_id names the supporter of an accepted link.
 * No address, location or contact columns. No role or permission changes. Inserts no rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentorship_programme_resources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained('mentorship_programmes')->cascadeOnDelete();
            $table->foreignUuid('module_id')->nullable()->constrained('mentorship_modules')->cascadeOnDelete();
            $table->foreignUuid('material_id')->nullable()->constrained('mentorship_materials')->cascadeOnDelete();
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('added_at');
            $table->timestampTz('removed_at')->nullable();
            $table->foreignUuid('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['programme_id', 'removed_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programme_resources
                ADD CONSTRAINT mentorship_programme_resources_one_item_check CHECK ((module_id IS NULL) <> (material_id IS NULL));
            CREATE UNIQUE INDEX mentorship_programme_resources_one_open_module ON mentorship_programme_resources (programme_id, module_id)
                WHERE removed_at IS NULL AND module_id IS NOT NULL;
            CREATE UNIQUE INDEX mentorship_programme_resources_one_open_material ON mentorship_programme_resources (programme_id, material_id)
                WHERE removed_at IS NULL AND material_id IS NOT NULL;
        SQL);

        foreach (['mentorship_module_assignments', 'mentorship_material_shares'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignUuid('programme_resource_id')->nullable()->constrained('mentorship_programme_resources')->nullOnDelete();
                $t->index('programme_resource_id');
            });
            DB::unprepared(<<<SQL
                ALTER TABLE {$table} DROP CONSTRAINT {$table}_withdraw_check;
                ALTER TABLE {$table} ADD CONSTRAINT {$table}_withdraw_check CHECK ((withdrawn_at IS NULL) = (withdraw_kind IS NULL)
                    AND (withdraw_kind IS NULL OR withdraw_kind IN ('withdrawn', 'mentorship_ended', 'resource_removed')));
            SQL);
        }

        Schema::table('mentorship_sessions', function (Blueprint $table) {
            $table->foreignUuid('programme_id')->nullable()->after('mentorship_id')->constrained('mentorship_programmes')->cascadeOnDelete();
            $table->index(['programme_id', 'starts_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_sessions DROP CONSTRAINT mentorship_sessions_kind_check;
            ALTER TABLE mentorship_sessions ADD CONSTRAINT mentorship_sessions_kind_check CHECK (kind IN ('one_to_one', 'group', 'programme'));
            ALTER TABLE mentorship_sessions ADD CONSTRAINT mentorship_sessions_programme_check
                CHECK ((kind = 'programme') = (programme_id IS NOT NULL) AND (kind <> 'programme' OR mentorship_id IS NULL));
            ALTER TABLE mentorship_sessions DROP CONSTRAINT mentorship_sessions_cancel_check;
            ALTER TABLE mentorship_sessions ADD CONSTRAINT mentorship_sessions_cancel_check CHECK ((status = 'cancelled') = (cancel_kind IS NOT NULL)
                AND (cancel_kind IS NULL OR cancel_kind IN ('cancelled', 'declined', 'not_confirmed', 'mentorship_ended', 'programme_ended')));
        SQL);

        Schema::create('mentorship_programme_milestone_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained('mentorship_programmes')->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('done_means', 500)->nullable();
            $table->unsignedSmallInteger('suggested_week')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
            $table->index(['programme_id', 'position']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programme_milestone_templates
                ADD CONSTRAINT mentorship_programme_milestone_templates_week_check CHECK (suggested_week IS NULL OR suggested_week BETWEEN 1 AND 78),
                ADD CONSTRAINT mentorship_programme_milestone_templates_title_check CHECK (length(trim(title)) >= 2);
        SQL);
        Schema::table('mentorship_milestones', function (Blueprint $table) {
            $table->foreignUuid('template_id')->nullable()->constrained('mentorship_programme_milestone_templates')->nullOnDelete();
            $table->index('template_id');
        });

        Schema::create('mentorship_programme_supporters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained('mentorship_programmes')->cascadeOnDelete();
            $table->foreignUuid('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->string('status', 10);
            $table->string('statement', 500)->nullable();
            $table->unsignedSmallInteger('sponsored_places')->nullable();
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('invited_at');
            $table->foreignUuid('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('responded_at')->nullable();
            $table->foreignUuid('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->string('ended_side', 12)->nullable();
            $table->timestampsTz();
            $table->index(['organisation_id', 'status']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programme_supporters
                ADD CONSTRAINT mentorship_programme_supporters_status_check CHECK (status IN ('invited', 'active', 'declined', 'ended')),
                ADD CONSTRAINT mentorship_programme_supporters_places_check CHECK (sponsored_places IS NULL OR sponsored_places BETWEEN 0 AND 500),
                ADD CONSTRAINT mentorship_programme_supporters_active_check CHECK (status <> 'active' OR responded_at IS NOT NULL),
                ADD CONSTRAINT mentorship_programme_supporters_side_check CHECK (ended_side IS NULL OR ended_side IN ('programme', 'supporter'));
            CREATE UNIQUE INDEX mentorship_programme_supporters_one_open ON mentorship_programme_supporters (programme_id, organisation_id)
                WHERE status IN ('invited', 'active');
        SQL);

        Schema::create('mentorship_programme_contributions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('programme_id')->constrained('mentorship_programmes')->cascadeOnDelete();
            $table->foreignUuid('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->foreignUuid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->string('description', 1000)->nullable();
            $table->string('url', 500);
            $table->string('usage', 12);
            $table->string('licence', 150)->nullable();
            $table->string('status', 10);
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_message', 500)->nullable();
            $table->foreignUuid('material_id')->nullable()->constrained('mentorship_materials')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['programme_id', 'status']);
            $table->index(['organisation_id', 'created_at']);
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programme_contributions
                ADD CONSTRAINT mentorship_programme_contributions_status_check CHECK (status IN ('submitted', 'accepted', 'declined')),
                ADD CONSTRAINT mentorship_programme_contributions_url_check CHECK (url LIKE 'https://%'),
                ADD CONSTRAINT mentorship_programme_contributions_usage_check CHECK (usage IN ('own', 'permission', 'open_licence')),
                ADD CONSTRAINT mentorship_programme_contributions_licence_check CHECK ((usage = 'open_licence') = (licence IS NOT NULL AND length(trim(licence)) > 0)),
                ADD CONSTRAINT mentorship_programme_contributions_reviewed_check CHECK (status = 'submitted' OR reviewed_at IS NOT NULL);
        SQL);

        Schema::table('mentorship_materials', function (Blueprint $table) {
            $table->foreignUuid('contributed_by_organisation_id')->nullable()->constrained('organisations')->nullOnDelete();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programme_events DROP CONSTRAINT mentorship_programme_events_subject_check;
            ALTER TABLE mentorship_programme_events ADD CONSTRAINT mentorship_programme_events_subject_check
                CHECK (subject IN ('programme', 'application', 'member', 'mentor', 'manager', 'resource', 'session', 'template', 'supporter', 'contribution'));
        SQL);
    }

    public function down(): void
    {
        // The append-only guard refuses deletions while the programme exists; the M7.7b rows go with this part.
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_programme_events DISABLE TRIGGER mentorship_programme_events_guard;
            DELETE FROM mentorship_programme_events WHERE subject IN ('resource', 'session', 'template', 'supporter', 'contribution');
            ALTER TABLE mentorship_programme_events ENABLE TRIGGER mentorship_programme_events_guard;
            ALTER TABLE mentorship_programme_events DROP CONSTRAINT mentorship_programme_events_subject_check;
            ALTER TABLE mentorship_programme_events ADD CONSTRAINT mentorship_programme_events_subject_check
                CHECK (subject IN ('programme', 'application', 'member', 'mentor', 'manager'));
        SQL);

        Schema::table('mentorship_materials', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contributed_by_organisation_id');
        });
        Schema::dropIfExists('mentorship_programme_contributions');
        Schema::dropIfExists('mentorship_programme_supporters');

        Schema::table('mentorship_milestones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('template_id');
        });
        Schema::dropIfExists('mentorship_programme_milestone_templates');

        DB::table('mentorship_sessions')->where('kind', 'programme')->delete();
        DB::table('mentorship_sessions')->where('cancel_kind', 'programme_ended')->update(['cancel_kind' => 'cancelled']);
        DB::unprepared(<<<'SQL'
            ALTER TABLE mentorship_sessions DROP CONSTRAINT mentorship_sessions_programme_check;
            ALTER TABLE mentorship_sessions DROP CONSTRAINT mentorship_sessions_kind_check;
            ALTER TABLE mentorship_sessions ADD CONSTRAINT mentorship_sessions_kind_check CHECK (kind IN ('one_to_one', 'group'));
            ALTER TABLE mentorship_sessions DROP CONSTRAINT mentorship_sessions_cancel_check;
            ALTER TABLE mentorship_sessions ADD CONSTRAINT mentorship_sessions_cancel_check CHECK ((status = 'cancelled') = (cancel_kind IS NOT NULL)
                AND (cancel_kind IS NULL OR cancel_kind IN ('cancelled', 'declined', 'not_confirmed', 'mentorship_ended')));
        SQL);
        Schema::table('mentorship_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('programme_id');
        });

        foreach (['mentorship_module_assignments', 'mentorship_material_shares'] as $table) {
            DB::table($table)->where('withdraw_kind', 'resource_removed')->update(['withdraw_kind' => 'withdrawn']);
            DB::unprepared(<<<SQL
                ALTER TABLE {$table} DROP CONSTRAINT {$table}_withdraw_check;
                ALTER TABLE {$table} ADD CONSTRAINT {$table}_withdraw_check CHECK ((withdrawn_at IS NULL) = (withdraw_kind IS NULL)
                    AND (withdraw_kind IS NULL OR withdraw_kind IN ('withdrawn', 'mentorship_ended')));
            SQL);
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('programme_resource_id');
            });
        }
        Schema::dropIfExists('mentorship_programme_resources');
    }
};
