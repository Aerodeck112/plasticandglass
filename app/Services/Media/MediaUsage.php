<?php

namespace App\Services\Media;

use App\Models\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Finds where a media item is referenced, so the library can warn before deleting it.
 */
class MediaUsage
{
    /**
     * table => [media FK column => label column]. Tables / columns that do not exist are skipped.
     *
     * @var array<string, array{columns: array<int, string>, label: string}>
     */
    public const REFERENCES = [
        'services' => ['columns' => ['hero_media_id', 'og_image_media_id'], 'label' => 'title'],
        'pages' => ['columns' => ['og_image_media_id'], 'label' => 'title'],
        'slides' => ['columns' => ['media_id', 'mobile_media_id'], 'label' => 'title'],
        'banners' => ['columns' => ['media_id'], 'label' => 'title'],
        'gallery_albums' => ['columns' => ['cover_media_id'], 'label' => 'title'],
        'gallery_items' => ['columns' => ['media_id'], 'label' => 'caption'],
        'portfolio_items' => ['columns' => ['cover_media_id', 'og_image_media_id'], 'label' => 'title'],
        'before_afters' => ['columns' => ['before_media_id', 'after_media_id'], 'label' => 'title'],
        'posts' => ['columns' => ['cover_media_id', 'og_image_media_id'], 'label' => 'title'],
    ];

    /** Settings that hold a media id. */
    public const SETTINGS = ['site.logo_media_id', 'site.favicon_media_id', 'seo.default_og_image_media_id'];

    /**
     * Human readable list of usages, e.g. ["Servicii: Înlocuire parbriz", "Setări: seo.default_og_image_media_id"].
     *
     * @return array<int, string>
     */
    public function for(Media $media): array
    {
        $id = $media->getKey();
        $usages = [];

        foreach (self::REFERENCES as $table => $definition) {
            try {
                $rows = DB::table($table)
                    ->where(function ($query) use ($definition, $id): void {
                        foreach ($definition['columns'] as $column) {
                            $query->orWhere($column, $id);
                        }
                    })
                    ->limit(25)
                    ->get(['id', $definition['label']]);
            } catch (Throwable) {
                continue;
            }

            foreach ($rows as $row) {
                $label = trim((string) ($row->{$definition['label']} ?? ''));
                $usages[] = __('cms.media.usage.'.$table).': '.($label !== '' ? $label : '#'.$row->id);
            }
        }

        // portfolio_items.gallery is a JSON array of media ids.
        try {
            foreach (DB::table('portfolio_items')->whereNotNull('gallery')->get(['id', 'title', 'gallery']) as $row) {
                $gallery = array_map('intval', (array) json_decode((string) $row->gallery, true));

                if (in_array((int) $id, $gallery, true)) {
                    $usages[] = __('cms.media.usage.portfolio_gallery').': '.$row->title;
                }
            }
        } catch (Throwable) {
            // table not available
        }

        foreach (self::SETTINGS as $key) {
            if ((int) settings($key, 0) === (int) $id) {
                $usages[] = __('cms.media.usage.settings').': '.$key;
            }
        }

        return array_values(array_unique($usages));
    }

    public function isUsed(Media $media): bool
    {
        return $this->for($media) !== [];
    }
}
