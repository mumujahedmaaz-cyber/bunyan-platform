<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Reference data safe for all environments
        $this->call(SiteMetricsSeeder::class);

        // Demo data exclusively in local development or test environments
        if (app()->environment('local', 'testing')) {
            $this->call(BunyanDemoSeeder::class);
        }
    }
}
