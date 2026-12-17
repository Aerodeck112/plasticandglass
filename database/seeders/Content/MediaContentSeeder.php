<?php

namespace Database\Seeders\Content;

use App\Models\Media;
use App\Services\Media\MediaManager;
use Illuminate\Database\Seeder;
use Throwable;

/**
 * Imports the authentic legacy photos (resources/content/media) into the media library with Romanian alt texts.
 * Idempotent: a file already imported into the content folder is not imported again.
 */
class MediaContentSeeder extends Seeder
{
    public function run(): void
    {
        $manifest = ContentSource::load('media');
        $manager = app(MediaManager::class);
        $folder = MediaManager::normalizeFolder($manifest['folder']);

        foreach ($manifest['files'] as $file => [$alt]) {
            if (self::find($file) !== null) {
                continue;
            }

            $path = ContentSource::path('media'.DIRECTORY_SEPARATOR.$file);

            if (! is_file($path)) {
                continue;
            }

            try {
                $manager->storeFromPath($path, $file, $folder, null, ['alt' => $alt, 'title' => $alt]);
            } catch (Throwable $exception) {
                // A photo that cannot be processed on this server (e.g. GD without JPEG) must not break the installation.
                report($exception);
                $this->command?->warn("Media skipped: {$file} ({$exception->getMessage()})");
            }
        }
    }

    /**
     * Media row of a content photo ("name.jpg" or "name"), or null when it was not imported.
     */
    public static function find(?string $file): ?Media
    {
        if ($file === null || $file === '') {
            return null;
        }

        $file = str_ends_with($file, '.jpg') ? $file : $file.'.jpg';
        $folder = MediaManager::normalizeFolder(ContentSource::load('media')['folder']);

        return Media::query()->where('folder', $folder)->where('filename', $file)->orderBy('id')->first();
    }

    public static function id(?string $file): ?int
    {
        return self::find($file)?->getKey();
    }
}
