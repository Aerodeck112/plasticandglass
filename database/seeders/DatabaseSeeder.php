<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with the base (production-safe) data only.
     *
     * Module teams may append their own idempotent, fact-free seeders below BaseDataSeeder.
     * Demo data for local development is opt-in: `php artisan db:seed --class=DemoDataSeeder`.
     */
    public function run(): void
    {
        $this->call([
            BaseDataSeeder::class,
            FormDefinitionsSeeder::class,
            AiKnowledgeSeeder::class,
        ]);
    }
}
