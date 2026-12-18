<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * `php artisan db:seed` / `migrate --seed`: a complete development site.
     *
     *  1. BaseDataSeeder – the production-safe base (roles, settings keys, pipeline, document types, departments,
     *     menus). The web installer and the updater call this one directly, never DatabaseSeeder.
     *  2. InitialContentSeeder – the real site content migrated from the legacy site (company data, services, pages,
     *     home sections, galleries, blog, redirects); it also runs FormDefinitionsSeeder and AiKnowledgeSeeder.
     *     In production it is an explicit, optional installer step.
     *
     * Every seeder is idempotent (safe to run again; an administrator's changes are kept). No users are created:
     * demo users/records for local development are opt-in – `php artisan db:seed --class=DemoDataSeeder`.
     */
    public function run(): void
    {
        $this->call(BaseDataSeeder::class);

        // Under PHPUnit the (slow) photo import is skipped; tests that need media call InitialContentSeeder themselves.
        $withMedia = InitialContentSeeder::$withMedia;
        InitialContentSeeder::$withMedia = $withMedia && ! app()->runningUnitTests();

        try {
            $this->call(InitialContentSeeder::class);
        } finally {
            InitialContentSeeder::$withMedia = $withMedia;
        }

        // Normally run by InitialContentSeeder already; kept explicit (and idempotent) so the forms and the AI knowledge
        // base exist even if the content seeder is ever trimmed.
        $this->call([
            FormDefinitionsSeeder::class,
            AiKnowledgeSeeder::class,
        ]);
    }
}
