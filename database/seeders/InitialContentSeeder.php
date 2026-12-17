<?php

namespace Database\Seeders;

use Database\Seeders\Content\BlogContentSeeder;
use Database\Seeders\Content\CompanySettingsSeeder;
use Database\Seeders\Content\GalleryContentSeeder;
use Database\Seeders\Content\HomeContentSeeder;
use Database\Seeders\Content\MediaContentSeeder;
use Database\Seeders\Content\PagesContentSeeder;
use Database\Seeders\Content\RedirectsContentSeeder;
use Database\Seeders\Content\ServicesContentSeeder;
use Illuminate\Database\Seeder;

/**
 * Initial public content of plasticandglass.ro: confirmed company identity, services, pages, legal documents,
 * homepage, menus, FAQs, authentic photos, blog drafts and the legacy redirects.
 *
 * Idempotent and non-destructive: rows are created only when missing (by slug / key), settings only while empty,
 * so it can run again after an update without touching what the administrator edited.
 *
 *   php artisan db:seed --class=InitialContentSeeder
 *
 * No testimonials, ratings, prices, opening hours or insurer names are seeded.
 */
class InitialContentSeeder extends Seeder
{
    /** Set to false to skip the (slow) photo import, e.g. in tests that do not need media. */
    public static bool $withMedia = true;

    public function run(): void
    {
        $this->call(MenusSeeder::class);
        $this->call(CompanySettingsSeeder::class);

        if (self::$withMedia) {
            $this->call(MediaContentSeeder::class);
        }

        $this->call([
            ServicesContentSeeder::class,
            PagesContentSeeder::class,
            HomeContentSeeder::class,
            GalleryContentSeeder::class,
            BlogContentSeeder::class,
            RedirectsContentSeeder::class,
        ]);

        foreach ([FormDefinitionsSeeder::class, AiKnowledgeSeeder::class] as $seeder) {
            if (class_exists($seeder)) {
                $this->call($seeder);
            }
        }
    }
}
