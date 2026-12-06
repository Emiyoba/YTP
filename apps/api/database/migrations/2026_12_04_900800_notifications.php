<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M3.8 (D-102 item D6, M3_PLAN §M3.8): a simple in-app notification list in each workspace, using
 * Laravel's database notifications. Each row's data carries the workspace (talent or employer), a
 * title, a short text, a link inside YTP and, for scheduled reminders, a key that stops repeats.
 * Rows go with the account (AccountDeletionService) and are never shown to anyone else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->uuidMorphs('notifiable');
            $table->jsonb('data');
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();

            $table->index(['notifiable_id', 'created_at']);
        });

        DB::unprepared(<<<'SQL'
            CREATE INDEX notifications_workspace_index ON notifications (notifiable_id, (data->>'workspace'), read_at);
            CREATE INDEX notifications_key_index ON notifications (notifiable_id, (data->>'key')) WHERE data ? 'key';
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
