<?php

namespace App\Services\Forms\Console;

use App\Services\Forms\Uploads\TempUploadStore;
use Illuminate\Console\Command;

class PurgeTempUploadsCommand extends Command
{
    protected $signature = 'forms:purge-temp-uploads {--hours=24 : Delete drafts not touched for this many hours}';

    protected $description = 'Șterge fișierele temporare ale formularelor abandonate (implicit: mai vechi de 24 de ore).';

    public function handle(TempUploadStore $store): int
    {
        $deleted = $store->purge(max(1, (int) $this->option('hours')));

        $this->info("Fișiere temporare șterse: {$deleted}");

        return self::SUCCESS;
    }
}
