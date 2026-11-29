<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M2 checkpoint 4.3, P4a: persistent read-state for owner notices (D-079).
 * Additive only: one nullable column on each of two checkpoint 4.3 tables.
 * Existing rows (if any) simply count as unread until the owner marks them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('moderation_appeals', function (Blueprint $table) {
            $table->timestamp('owner_seen_at')->nullable();
        });
        Schema::table('moderation_identity_access', function (Blueprint $table) {
            $table->timestamp('owner_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('moderation_identity_access', fn (Blueprint $table) => $table->dropColumn('owner_seen_at'));
        Schema::table('moderation_appeals', fn (Blueprint $table) => $table->dropColumn('owner_seen_at'));
    }
};
