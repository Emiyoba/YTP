<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M1 Identity: split the name, and add account status and workspace state.
 * Additive change on top of the M0 users table (no M0 migration is edited).
 * Existing rows (if any) keep their data: `name` is split into first/last.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('first_name', 100)->nullable()->after('id');
            $table->string('last_name', 100)->nullable()->after('first_name');
            $table->string('status', 20)->default('active')->index()->after('password');
            $table->timestamp('suspended_at')->nullable()->after('status');
            $table->timestamp('last_login_at')->nullable()->after('suspended_at');
            $table->string('active_workspace', 30)->nullable()->after('last_login_at');
        });

        DB::statement("UPDATE users SET first_name = split_part(name, ' ', 1), last_name = trim(substr(name, length(split_part(name, ' ', 1)) + 1))");

        Schema::table('users', function (Blueprint $table) {
            $table->string('first_name', 100)->nullable(false)->change();
            $table->string('last_name', 100)->nullable(false)->default('')->change();
            $table->dropColumn('name');
        });

        // Emails are stored lower-case by the app; this enforces it in the database too.
        DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (lower(email))');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('active', 'suspended'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_status_check');
        DB::statement('DROP INDEX IF EXISTS users_email_lower_unique');

        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->default('');
        });
        DB::statement("UPDATE users SET name = trim(first_name || ' ' || last_name)");

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['first_name', 'last_name', 'status', 'suspended_at', 'last_login_at', 'active_workspace']);
        });
    }
};
