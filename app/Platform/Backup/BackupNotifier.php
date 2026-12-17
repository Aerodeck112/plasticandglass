<?php

namespace App\Platform\Backup;

use App\Models\Backup;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tells administrators that a backup (or its off-site copy) failed: in-app database notification.
 * Recipients come from App\Services\System\NotificationRouter (event `backup.failed`) when that
 * service exists, otherwise every active user allowed to see backups.
 */
class BackupNotifier
{
    public function failed(Backup $backup, string $reason): void
    {
        try {
            $recipients = $this->recipients();

            if ($recipients->isEmpty()) {
                return;
            }

            Notification::make()
                ->title('Copia de siguranță a eșuat')
                ->body(Str::limit(($backup->filename ? $backup->filename.': ' : '').$reason, 300))
                ->danger()
                ->sendToDatabase($recipients);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @return Collection<int, User>
     */
    public function recipients(): Collection
    {
        $router = 'App\\Services\\System\\NotificationRouter';

        if (class_exists($router)) {
            try {
                $users = app($router)->recipientsFor('backup.failed');

                if ($users instanceof Collection && $users->isNotEmpty()) {
                    return $users;
                }
            } catch (Throwable) {
                // fall back below
            }
        }

        return User::query()->where('is_active', true)->get()
            ->filter(fn (User $user): bool => (bool) rescue(fn () => $user->can('backups.view'), false, false))
            ->values();
    }
}
