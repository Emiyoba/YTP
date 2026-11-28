<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M1 role requests (D-030): Employer, Mentor and Training Partner are obtained
 * only by request + IAZ approval. A pending request grants nothing; only
 * approval writes to role_user.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->boolean('requestable')->default(false)->after('self_registrable');
        });

        Schema::create('role_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('role_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->string('message', 1000)->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 1000)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        DB::statement("ALTER TABLE role_requests ADD CONSTRAINT role_requests_status_check CHECK (status IN ('pending', 'approved', 'rejected'))");
        // At most one open request per user and role.
        DB::statement("CREATE UNIQUE INDEX role_requests_one_pending ON role_requests (user_id, role_id) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('role_requests');
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('requestable');
        });
    }
};
