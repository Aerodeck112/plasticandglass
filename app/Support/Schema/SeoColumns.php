<?php

namespace App\Support\Schema;

use Illuminate\Database\Schema\Blueprint;

/**
 * Reusable SEO column set (pairs with App\Support\Concerns\HasSeo).
 *
 * Usage in a migration: SeoColumns::add($table);
 * (also available as the Blueprint macro `$table->seoColumns()` once the app has booted).
 */
class SeoColumns
{
    public const COLUMNS = ['meta_title', 'meta_description', 'canonical_url', 'robots', 'og_image_media_id'];

    public static function add(Blueprint $table): void
    {
        $table->string('meta_title')->nullable();
        $table->string('meta_description', 500)->nullable();
        $table->string('canonical_url', 500)->nullable();
        $table->string('robots', 64)->nullable();
        $table->foreignId('og_image_media_id')->nullable()->constrained('media')->nullOnDelete();
    }

    public static function drop(Blueprint $table): void
    {
        $table->dropConstrainedForeignId('og_image_media_id');
        $table->dropColumn(['meta_title', 'meta_description', 'canonical_url', 'robots']);
    }
}
