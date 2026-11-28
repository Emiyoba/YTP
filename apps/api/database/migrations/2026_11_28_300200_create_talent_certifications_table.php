<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 3: certifications (M2_PLAN §1a, D-048, D-051). Optional for
 * profile completion. The credential URL is stored only: never fetched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_certifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('issuer', 150);
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('credential_id', 100)->nullable();
            $table->string('credential_url', 2048)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('verification_status', 20)->default('self_declared');
            $table->uuid('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('verification_note', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'position']);
        });

        foreach ([
            'expires_on IS NULL OR issued_on IS NULL OR expires_on >= issued_on',
            "issued_on IS NULL OR issued_on >= DATE '1950-01-01'",
            'issued_on IS NULL OR EXTRACT(DAY FROM issued_on) = 1',
            'expires_on IS NULL OR EXTRACT(DAY FROM expires_on) = 1',
            "credential_url IS NULL OR credential_url LIKE 'https://%'",
            'char_length(name) >= 2 AND char_length(issuer) >= 2',
            // Throughout M2 every record is self-declared (D-051).
            "verification_status = 'self_declared' AND verified_by IS NULL AND verified_at IS NULL AND verification_note IS NULL",
        ] as $i => $check) {
            DB::statement("ALTER TABLE talent_certifications ADD CONSTRAINT talent_certifications_check_{$i} CHECK ({$check})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_certifications');
    }
};
