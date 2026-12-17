<?php

namespace App\Console\Commands\Platform;

use App\Platform\Pwa\IconGenerator;
use Illuminate\Console\Command;
use Throwable;

class PwaIconsCommand extends Command
{
    protected $signature = 'platform:pwa-icons {source? : Logo image (PNG/JPG/WebP). Omit to redraw the built-in monogram} {--background= : Background colour, e.g. #111827}';

    protected $description = 'Generate the admin PWA icon set (public/pwa/icons) from a logo file or the built-in monogram';

    public function handle(): int
    {
        $generator = new IconGenerator((string) ($this->option('background') ?: config('platform.pwa.background_color', '#111827')));
        $directory = public_path((string) config('platform.pwa.icons_path', 'pwa/icons'));

        try {
            $files = $this->argument('source')
                ? $generator->fromSource((string) $this->argument('source'), $directory)
                : $generator->monogram($directory);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($files as $file) {
            $this->line('  '.$file);
        }

        $this->info(count($files).' pictograme generate.');

        return self::SUCCESS;
    }
}
