<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds reference data only. No demo users or invented content (D-010):
     * create the first administrator with `php artisan ytp:create-super-admin`.
     */
    public function run(): void
    {
        $this->call(RbacSeeder::class);
    }
}
