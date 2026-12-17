<?php

namespace Database\Seeders\Content;

use App\Models\BeforeAfter;
use App\Models\GalleryAlbum;
use App\Models\GalleryItem;
use App\Models\PortfolioItem;
use App\Models\Service;
use Illuminate\Database\Seeder;

/**
 * Gallery albums, the single authentic before/after pair and its portfolio case.
 * Nothing is created when the photos were not imported (no empty albums, no illustrative stand-ins).
 */
class GalleryContentSeeder extends Seeder
{
    public function run(): void
    {
        $manifest = ContentSource::load('media');
        $order = 0;

        foreach ($manifest['albums'] as $slug => $album) {
            $files = array_keys(array_filter($manifest['files'], static fn (array $file): bool => ($file[1] ?? null) === $slug));
            $media = array_filter(array_map(MediaContentSeeder::find(...), $files));

            if ($media === [] || GalleryAlbum::query()->where('slug', $slug)->exists()) {
                continue;
            }

            $row = GalleryAlbum::query()->create([
                'slug' => $slug,
                'title' => $album['title'],
                'description' => $album['description'] ?? null,
                'cover_media_id' => MediaContentSeeder::id($album['cover'] ?? null) ?? reset($media)->getKey(),
                'sort_order' => ++$order * 10,
                'is_published' => true,
            ]);

            $position = 0;

            foreach ($media as $item) {
                GalleryItem::query()->create([
                    'album_id' => $row->getKey(),
                    'media_id' => $item->getKey(),
                    'caption' => $item->alt,
                    'sort_order' => ++$position * 10,
                ]);
            }
        }

        $pair = $manifest['before_after'];
        $before = MediaContentSeeder::id($pair['before']);
        $after = MediaContentSeeder::id($pair['after']);

        if ($before !== null && $after !== null) {
            BeforeAfter::query()->firstOrCreate(['title' => $pair['title']], [
                'description' => $pair['description'],
                'service_id' => Service::query()->where('slug', $pair['service'])->value('id'),
                'before_media_id' => $before,
                'after_media_id' => $after,
                'is_illustrative' => false,
                'sort_order' => 10,
                'is_published' => true,
            ]);
        }

        $case = $manifest['portfolio'];
        $cover = MediaContentSeeder::id($case['cover']);

        if ($cover !== null) {
            PortfolioItem::query()->firstOrCreate(['slug' => $case['slug']], [
                'title' => $case['title'],
                'summary' => $case['summary'],
                'body' => $case['body'],
                'service_id' => Service::query()->where('slug', $case['service'])->value('id'),
                'vehicle_label' => $case['vehicle_label'],
                'cover_media_id' => $cover,
                'gallery' => array_values(array_filter(array_map(MediaContentSeeder::id(...), $case['gallery']))),
                'is_published' => true,
                'meta_title' => $case['meta_title'],
                'meta_description' => $case['meta_description'],
            ]);
        }
    }
}
