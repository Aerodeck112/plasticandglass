<?php

namespace App\Platform\Cron;

use App\Platform\Install\RequirementsChecker;

/**
 * Builds the exact cron lines to paste into cPanel → "Cron Jobs".
 */
class CronInstructions
{
    /** Usual locations of the PHP 8.3 CLI binary on cPanel / CloudLinux / DirectAdmin servers. */
    public const CANDIDATES = [
        '/usr/local/bin/php',
        '/usr/bin/php',
        '/opt/cpanel/ea-php83/root/usr/bin/php',
        '/opt/cpanel/ea-php84/root/usr/bin/php',
        '/opt/alt/php83/usr/bin/php',
        '/opt/alt/php84/usr/bin/php',
        '/usr/local/bin/ea-php83',
        '/usr/bin/php8.3',
        '/usr/local/php83/bin/php',
    ];

    /**
     * @return array{artisan: string, binaries: list<array{path: string, detected: bool}>, command: string, lines: list<string>, fallback_line: string, web_url: ?string, web_lines: list<string>}
     */
    public function build(string $siteUrl, ?string $secret): array
    {
        $artisan = base_path('artisan');
        $binaries = $this->binaries();
        $command = RequirementsChecker::functionAvailable('proc_open') ? 'schedule:run' : 'platform:cron';

        $lines = array_map(
            fn (array $binary): string => "* * * * * {$binary['path']} {$artisan} {$command} >/dev/null 2>&1",
            $binaries,
        );

        $webUrl = $secret ? rtrim($siteUrl, '/').'/cron/'.$secret : null;

        return [
            'artisan' => $artisan,
            'binaries' => $binaries,
            'command' => $command,
            'lines' => $lines,
            'fallback_line' => "* * * * * {$binaries[0]['path']} {$artisan} platform:cron >/dev/null 2>&1",
            'web_url' => $webUrl,
            'web_lines' => $webUrl ? [
                "* * * * * curl -fsS -m 55 '{$webUrl}' >/dev/null 2>&1",
                "* * * * * wget -q -T 55 -O /dev/null '{$webUrl}'",
            ] : [],
        ];
    }

    /**
     * Candidate CLI binaries, the ones that exist on this server first.
     *
     * @return list<array{path: string, detected: bool}>
     */
    public function binaries(): array
    {
        $candidates = self::CANDIDATES;

        // Next to the running binary (php-fpm / lsphp live beside the CLI on most builds).
        if (PHP_BINDIR !== '') {
            array_unshift($candidates, PHP_BINDIR.'/php');
        }

        if (PHP_SAPI === 'cli' && PHP_BINARY !== '') {
            array_unshift($candidates, PHP_BINARY);
        }

        $out = [];

        foreach (array_values(array_unique($candidates)) as $path) {
            $out[] = ['path' => $path, 'detected' => @is_file($path) && @is_executable($path)];
        }

        usort($out, fn (array $a, array $b): int => $b['detected'] <=> $a['detected']);

        return $out;
    }
}
