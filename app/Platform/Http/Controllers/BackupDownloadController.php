<?php

namespace App\Platform\Http\Controllers;

use App\Enums\BackupStatus;
use App\Models\Backup;
use App\Platform\Backup\BackupManager;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Authorised, audited, streamed download of a backup archive (never exposed under the web root).
 * Requires the `backups.create` permission (administrators); every download is written to the audit log.
 */
class BackupDownloadController extends Controller
{
    public function __invoke(Backup $backup, BackupManager $manager): StreamedResponse
    {
        Gate::authorize('backups.create');

        $path = $manager->path($backup);

        abort_unless($backup->status === BackupStatus::Completed && is_file($path), 404);

        audit('backup.downloaded', $backup, ['filename' => $backup->filename, 'size' => $backup->size]);

        return response()->streamDownload(function () use ($path): void {
            $handle = fopen($path, 'rb');

            while ($handle !== false && ! feof($handle)) {
                echo fread($handle, 1 << 20);
                flush();
            }

            if ($handle !== false) {
                fclose($handle);
            }
        }, basename($path), [
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) filesize($path),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
