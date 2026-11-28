<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 2 reference data (D-037, D-045). Rows are synced from
 * config/reference.php; slugs are stable; entries are retired, never deleted
 * once referenced (foreign keys from user data use RESTRICT).
 */
return new class extends Migration
{
    private const TABLES = ['industries', 'provinces', 'languages'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->uuid('id')->primary();
                $table->string('slug', 60)->unique();
                $table->string('name', 120);
                if ($name === 'languages') {
                    $table->jsonb('alternative_names')->nullable();
                }
                $table->string('status', 10)->default('active')->index();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_status_check CHECK (status IN ('active', 'inactive', 'retired'))");
        }

        // Empty until an official dataset (ZamStats preferred) is approved and imported.
        Schema::create('districts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('province_id')->constrained()->restrictOnDelete();
            $table->string('slug', 80)->unique();
            $table->string('name', 120);
            $table->string('official_code', 30)->nullable();
            $table->string('source', 120);
            $table->string('edition', 60);
            $table->string('status', 10)->default('active')->index();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE districts ADD CONSTRAINT districts_status_check CHECK (status IN ('active', 'inactive', 'retired'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('districts');
        foreach (array_reverse(self::TABLES) as $name) {
            Schema::dropIfExists($name);
        }
    }
};
