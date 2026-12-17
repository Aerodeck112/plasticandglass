<?php

namespace App\Services\Media\Console;

use App\Services\Media\MediaException;
use App\Services\Media\MediaManager;
use Illuminate\Console\Command;

/**
 * Imports a local directory of images into the media library (e.g. the legacy site assets in migration/legacy-site/assets).
 */
class ImportMediaCommand extends Command
{
    protected $signature = 'media:import {path : Directory with images (absolute or relative to the project root)}
        {--folder= : Media library folder to file the images under}
        {--force : Import again files that were already imported into the folder}';

    protected $description = 'Importă în biblioteca media toate imaginile dintr-un director local';

    public function handle(MediaManager $media): int
    {
        $path = (string) $this->argument('path');
        $directory = is_dir($path) ? $path : base_path($path);

        try {
            $result = $media->importDirectory($directory, $this->option('folder') ?: null, (bool) $this->option('force'));
        } catch (MediaException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($result['failed'] as $file => $reason) {
            $this->warn("{$file}: {$reason}");
        }

        $this->info(__('cms.media.import_summary', [
            'imported' => count($result['imported']),
            'skipped' => count($result['skipped']),
            'failed' => count($result['failed']),
        ]));

        return self::SUCCESS;
    }
}
