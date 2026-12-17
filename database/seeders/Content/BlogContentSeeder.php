<?php

namespace Database\Seeders\Content;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Database\Seeder;

/**
 * Blog categories and the ten launch articles.
 *
 * The articles were written with AI assistance, so they are stored as DRAFTS flagged `ai_generated`:
 * an editor has to review and publish each one (see docs/internal/CONTENT_STRATEGY.md for the calendar).
 */
class BlogContentSeeder extends Seeder
{
    public function run(): void
    {
        $order = 0;
        $categories = [];

        foreach (ContentSource::load('site')['post_categories'] as $slug => $row) {
            $categories[$slug] = PostCategory::query()->firstOrCreate(['slug' => $slug], [
                'name' => $row['name'],
                'description' => $row['description'] ?? null,
                'sort_order' => ++$order * 10,
            ])->getKey();
        }

        foreach (ContentSource::posts() as $row) {
            Post::query()->firstOrCreate(['slug' => $row['slug']], [
                'title' => $row['title'],
                'excerpt' => $row['excerpt'] ?? null,
                'body' => $row['body'],
                'cover_media_id' => MediaContentSeeder::id($row['cover'] ?? null),
                'category_id' => $categories[$row['category']] ?? null,
                'status' => PostStatus::Draft,
                'published_at' => null,
                'ai_generated' => true,
                'meta_title' => $row['meta_title'] ?? null,
                'meta_description' => $row['meta_description'] ?? null,
            ]);
        }
    }
}
