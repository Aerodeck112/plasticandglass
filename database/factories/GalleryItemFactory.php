<?php

namespace Database\Factories;

use App\Models\GalleryAlbum;
use App\Models\GalleryItem;
use App\Models\Media;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GalleryItem>
 */
class GalleryItemFactory extends Factory
{
    protected $model = GalleryItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'album_id' => GalleryAlbum::factory(),
            'media_id' => Media::factory(),
        ];
    }
}
