<?php

namespace Database\Factories;

use App\Models\Media;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Media>
 */
class MediaFactory extends Factory
{
    protected $model = Media::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'path' => 'test/'.Str::uuid().'.jpg',
            'filename' => Str::uuid().'.jpg',
            'mime' => 'image/jpeg',
            'size' => 1024,
            'width' => 1600,
            'height' => 900,
        ];
    }
}
