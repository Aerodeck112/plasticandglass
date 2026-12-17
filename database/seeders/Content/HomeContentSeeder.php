<?php

namespace Database\Seeders\Content;

use App\Models\HomeSection;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Service;
use App\Models\Slide;
use Database\Seeders\MenusSeeder;
use Illuminate\Database\Seeder;

/**
 * Hero slides, homepage sections (docs/internal/HOME_SECTIONS_CONTRACT.md) and the navigation menus.
 * A menu is filled only while it has no items; slides and sections are created only when missing.
 */
class HomeContentSeeder extends Seeder
{
    public function run(): void
    {
        $site = ContentSource::load('site');

        foreach ($site['slides'] as $index => $row) {
            Slide::query()->firstOrCreate(['title' => $row['title']], [
                'subtitle' => $row['subtitle'] ?? null,
                'text' => $row['text'] ?? null,
                'cta_label' => $row['cta_label'] ?? null,
                'cta_url' => $row['cta_url'] ?? null,
                'secondary_cta_label' => $row['secondary_cta_label'] ?? null,
                'secondary_cta_url' => $row['secondary_cta_url'] ?? null,
                'media_id' => MediaContentSeeder::id($row['media'] ?? null),
                'service_id' => isset($row['service']) ? Service::query()->where('slug', $row['service'])->value('id') : null,
                'sort_order' => ($index + 1) * 10,
                'is_active' => true,
            ]);
        }

        $workshopMedia = array_values(array_filter(array_map(
            MediaContentSeeder::id(...),
            ContentSource::load('media')['workshop'],
        )));

        $order = 0;

        foreach ($site['home_sections'] as $key => $row) {
            $content = $row['content'] ?? [];

            if ($key === 'workshop' && $workshopMedia !== []) {
                $content['media_ids'] = $workshopMedia;
            }

            HomeSection::query()->firstOrCreate(['key' => $key], [
                'title' => $row['title'] ?? null,
                'subtitle' => $row['subtitle'] ?? null,
                'content' => $content,
                'is_visible' => true,
                'sort_order' => ++$order * 10,
            ]);
        }

        foreach ($site['menus'] as $key => $items) {
            $menu = Menu::query()->firstOrCreate(['key' => $key], ['name' => MenusSeeder::MENUS[$key] ?? $key]);

            if ($menu->allItems()->exists()) {
                continue;
            }

            $this->createItems($menu, $items, null);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function createItems(Menu $menu, array $items, ?int $parentId): void
    {
        foreach ($items as $index => $item) {
            $created = MenuItem::query()->create([
                'menu_id' => $menu->getKey(),
                'parent_id' => $parentId,
                'label' => $item['label'],
                'url' => $item['url'],
                'target' => $item['target'] ?? '_self',
                'sort_order' => ($index + 1) * 10,
                'is_visible' => true,
            ]);

            if (! empty($item['children'])) {
                $this->createItems($menu, $item['children'], $created->getKey());
            }
        }
    }
}
