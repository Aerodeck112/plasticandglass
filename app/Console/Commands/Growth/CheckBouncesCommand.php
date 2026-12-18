<?php

namespace App\Console\Commands\Growth;

use App\Services\EmailMarketing\ImapBounceChecker;
use App\Services\Crm\Console\RecordsCronRun;
use Illuminate\Console\Command;
use RuntimeException;

class CheckBouncesCommand extends Command
{
    use RecordsCronRun;

    protected $signature = 'email:bounces-check';

    protected $description = 'Citește mesajele de respingere din căsuța IMAP dedicată (doar dacă extensia PHP imap există și este configurată).';

    public function handle(ImapBounceChecker $checker): int
    {
        // Recorded in `cron_runs` like the CRM / System commands (Sistem → Stare sistem shows whether cron is alive).
        return $this->recorded(function () use ($checker): string {
            if (! $checker->isSupported() || ! $checker->isConfigured()) {
                return $checker->isSupported() ? (string) __('growth.bounces.imap.not_configured') : (string) __('growth.bounces.imap.unsupported');
            }

            $result = $checker->check();

            if (! $result['ok']) {
                throw new RuntimeException((string) $result['message']);
            }

            return (string) $result['message'];
        });
    }
}
