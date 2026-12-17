<?php

namespace App\Console\Commands\Growth;

use App\Services\EmailMarketing\ImapBounceChecker;
use Illuminate\Console\Command;

class CheckBouncesCommand extends Command
{
    protected $signature = 'email:bounces-check';

    protected $description = 'Citește mesajele de respingere din căsuța IMAP dedicată (doar dacă extensia PHP imap există și este configurată).';

    public function handle(ImapBounceChecker $checker): int
    {
        if (! $checker->isSupported() || ! $checker->isConfigured()) {
            $this->line($checker->isSupported() ? (string) __('growth.bounces.imap.not_configured') : (string) __('growth.bounces.imap.unsupported'));

            return self::SUCCESS;
        }

        $result = $checker->check();
        $this->line($result['message']);

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
