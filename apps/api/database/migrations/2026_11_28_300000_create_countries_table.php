<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Stage 3: countries reference data (D-049). ISO 3166-1 alpha-2 codes,
 * seeded from the recorded source in database/data/countries.json. Same
 * governance as other reference data (D-045): stable slugs, statuses,
 * never deleted once referenced (FKs use RESTRICT).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 60)->unique();
            $table->char('iso_alpha2', 2)->unique();
            $table->string('name', 120);
            $table->string('status', 10)->default('active')->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE countries ADD CONSTRAINT countries_status_check CHECK (status IN ('active', 'inactive', 'retired'))");
        DB::statement("ALTER TABLE countries ADD CONSTRAINT countries_iso_alpha2_format CHECK (iso_alpha2 ~ '^[A-Z]{2}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('countries');
    }
};
