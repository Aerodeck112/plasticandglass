<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Everything a fresh installation needs to work, and nothing invented:
 * roles/permissions, pipeline, claim document checklist, departments, empty menus, setting keys.
 *
 * Idempotent – called by `php artisan db:seed`, by the web installer and after updates.
 * It deliberately seeds NO users, NO insurers, NO testimonials and NO company data.
 */
class BaseDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            DefaultSettingsSeeder::class,
            PipelineStagesSeeder::class,
            ClaimDocumentTypesSeeder::class,
            DepartmentsSeeder::class,
            MenusSeeder::class,
        ]);
    }
}
