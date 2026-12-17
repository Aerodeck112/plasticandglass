<?php

namespace Database\Seeders\Content;

use App\Models\Faq;
use App\Models\Service;
use Illuminate\Database\Seeder;

/**
 * Service pages (10 published + 2 unpublished drafts) and the general FAQs. Existing rows are never overwritten.
 */
class ServicesContentSeeder extends Seeder
{
    public function run(): void
    {
        foreach (ContentSource::load('services') as $index => $row) {
            Service::query()->firstOrCreate(['slug' => $row['slug']], [
                'title' => $row['title'],
                'short_title' => $row['short_title'] ?? null,
                'category' => $row['category'] ?? null,
                'excerpt' => $row['excerpt'] ?? null,
                'body' => $row['body'] ?? null,
                'process_steps' => $row['process_steps'] ?? [],
                'faqs' => $row['faqs'] ?? [],
                'benefits' => $row['benefits'] ?? [],
                'icon' => $row['icon'] ?? null,
                'animation' => $row['animation'] ?? null,
                'show_on_home' => (bool) ($row['show_on_home'] ?? false),
                'sort_order' => ($index + 1) * 10,
                'is_published' => (bool) ($row['is_published'] ?? false),
                'meta_title' => $row['meta_title'] ?? null,
                'meta_description' => $row['meta_description'] ?? null,
                'hero_media_id' => MediaContentSeeder::id($row['hero'] ?? null),
            ]);
        }

        foreach (ContentSource::load('site')['faqs'] as $index => $row) {
            Faq::query()->firstOrCreate(['question' => $row['question']], [
                'answer' => $row['answer'],
                'category' => $row['category'] ?? null,
                'service_id' => null,
                'sort_order' => ($index + 1) * 10,
                'is_published' => true,
            ]);
        }
    }
}
