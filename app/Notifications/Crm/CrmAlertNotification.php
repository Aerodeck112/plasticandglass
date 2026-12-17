<?php

namespace App\Notifications\Crm;

use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/**
 * Generic CRM database notification rendered by the Filament notification centre.
 */
class CrmAlertNotification extends Notification
{
    public function __construct(
        public string $title,
        public ?string $body = null,
        public ?string $url = null,
        public string $icon = 'heroicon-o-bell',
        public string $color = 'primary',
        public string $kind = 'crm',
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $notification = FilamentNotification::make()
            ->title($this->title)
            ->body($this->body)
            ->icon($this->icon)
            ->iconColor($this->color);

        if ($this->url) {
            $notification->actions([
                Action::make('view')->label(__('crm.notifications.open'))->url($this->url)->markAsRead(),
            ]);
        }

        return $notification->getDatabaseMessage() + ['kind' => $this->kind];
    }
}
