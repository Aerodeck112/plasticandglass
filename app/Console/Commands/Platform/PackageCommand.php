<?php

namespace App\Console\Commands\Platform;

use App\Platform\Update\PackageBuilder;
use Illuminate\Console\Command;
use Throwable;

class PackageCommand extends Command
{
    protected $signature = 'platform:package
        {--update : Build an update package instead of the full installable ZIP}
        {--from= : (update) version the package upgrades from, e.g. 1.0.0}
        {--min-from= : (update) lowest installed version the package may be applied to (default: --from)}
        {--from-index= : (update) path of the <from> version file index (default: dist/plasticandglass-v<from>.files.json)}
        {--sign-key= : (update) Ed25519 secret key (base64) or path to a file holding it; default env PLATFORM_UPDATE_SIGNING_KEY}
        {--allow-missing-build : Do not fail when public/build is missing (tests only – the package is NOT releasable)}
        {--skip-composer : Do not install production vendor (tests only)}
        {--dist= : Output directory (default: dist/)}';

    protected $description = 'Build dist/plasticandglass-v<version>.zip (full) or a signed update package (--update --from=<version>)';

    public function handle(): int
    {
        $builder = (new PackageBuilder(base_path(), $this->option('dist') ?: base_path('dist')))
            ->onLog(fn (string $line) => $this->line('  '.$line));

        $options = [
            'allow_missing_build' => (bool) $this->option('allow-missing-build'),
            'skip_composer' => (bool) $this->option('skip-composer'),
        ];

        try {
            if ($this->option('update')) {
                $from = (string) $this->option('from');

                if ($from === '') {
                    $this->error('--update necesită --from=<versiune>.');

                    return self::FAILURE;
                }

                $key = $this->option('sign-key') ?: env('PLATFORM_UPDATE_SIGNING_KEY') ?: getenv('PLATFORM_UPDATE_SIGNING_KEY') ?: null;

                $result = $builder->update($from, $options + [
                    'sign_key' => $key,
                    'min_from' => $this->option('min-from') ?: null,
                    'from_index' => $this->option('from-index') ?: null,
                ]);

                $this->info('Pachet de actualizare: '.$result['zip']);
                $this->line("  fișiere: {$result['files']}, eliminate: {$result['removed']}".($result['complete'] ? ' (pachet complet – indexul versiunii anterioare lipsea)' : ''));

                if (! $result['signed']) {
                    $this->warn('  PACHET NESEMNAT: va fi respins de orice instalare care nu are platform.allow_unsigned_updates=true (doar dezvoltare).');
                } else {
                    $this->line('  semnat Ed25519 (manifest.sig).');
                }

                return self::SUCCESS;
            }

            $result = $builder->full($options);
            $this->info('Pachet de instalare: '.$result['zip']);
            $this->line(sprintf('  %d fișiere, %.1f MB; index: %s', $result['files'], $result['bytes'] / 1048576, $result['index']));

            if ($options['allow_missing_build'] && ! is_file(base_path('public/build/manifest.json'))) {
                $this->warn('  ATENȚIE: public/build lipsește – acest pachet NU este destinat livrării.');
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
