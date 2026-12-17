<?php

namespace App\Services\Portal\Console;

use App\Models\PortalToken;
use Illuminate\Console\Command;

class PurgePortalTokensCommand extends Command
{
    protected $signature = 'portal:purge-tokens {--days=30 : Keep expired / revoked tokens for this many days}';

    protected $description = 'Șterge linkurile de acces în portal expirate sau revocate de mai mult de 30 de zile.';

    public function handle(): int
    {
        $threshold = now()->subDays(max(1, (int) $this->option('days')));

        $deleted = PortalToken::query()
            ->where(fn ($q) => $q->where('expires_at', '<', $threshold)->orWhere('revoked_at', '<', $threshold))
            ->delete();

        $this->info("Linkuri de acces șterse: {$deleted}");

        return self::SUCCESS;
    }
}
