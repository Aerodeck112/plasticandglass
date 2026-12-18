<?php

namespace App\Console\Commands\Platform;

use App\Platform\Health\SystemHealth;
use Illuminate\Console\Command;

class DoctorCommand extends Command
{
    protected $signature = 'platform:doctor {--json : Machine readable output}';

    protected $description = 'Check the installation (database, cron, backups, permissions, security switches); exit code 1 when a check fails';

    public function handle(SystemHealth $health): int
    {
        $checks = $health->checks();

        if ($this->option('json')) {
            $this->line((string) json_encode(['info' => $health->info(), 'checks' => $checks], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            $this->table(['', 'Valoare'], array_map(fn (string $k, string $v): array => [$k, $v], array_keys($health->info()), array_values($health->info())));
            $marks = ['ok' => '<info>OK</info>', 'warn' => '<comment>ATENȚIE</comment>', 'fail' => '<error>EROARE</error>'];
            $this->table(['Verificare', 'Stare', 'Detalii'], array_map(fn (array $c): array => [$c['label'], $marks[$c['status']], $c['detail']], $checks));
        }

        return in_array('fail', array_column($checks, 'status'), true) ? self::FAILURE : self::SUCCESS;
    }
}
