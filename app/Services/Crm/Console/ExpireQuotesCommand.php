<?php

namespace App\Services\Crm\Console;

use App\Services\Crm\QuoteService;
use Illuminate\Console\Command;

class ExpireQuotesCommand extends Command
{
    use RecordsCronRun;

    protected $signature = 'crm:expire-quotes';

    protected $description = 'Marks sent / viewed quotes whose validity date has passed as expired.';

    public function handle(QuoteService $quotes): int
    {
        return $this->recorded(fn (): string => 'Expired quotes: '.$quotes->expireOverdue());
    }
}
