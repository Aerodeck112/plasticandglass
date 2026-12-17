<?php

namespace App\Filament\Pages\System;

use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use UnitEnum;

/**
 * Sistem → Notificările mele: the signed-in user's own database notifications (mark read / unread, delete).
 * A user can only ever see and change their OWN notifications.
 */
class MyNotifications extends Page
{
    use WithPagination;

    protected string $view = 'filament.system.my-notifications';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static ?string $navigationLabel = 'Notificările mele';

    protected static ?string $title = 'Notificările mele';

    protected static ?string $slug = 'system/notifications';

    protected static ?int $navigationSort = 50;

    #[Url]
    public string $filter = 'all';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $user->can('notifications.view');
    }

    public static function getNavigationBadge(): ?string
    {
        $user = Filament::auth()->user();
        $count = $user instanceof User ? $user->unreadNotifications()->count() : 0;

        return $count > 0 ? (string) $count : null;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function updatedFilter(): void
    {
        $this->filter = in_array($this->filter, ['all', 'unread'], true) ? $this->filter : 'all';
        $this->resetPage();
    }

    public function getNotifications(): LengthAwarePaginator
    {
        $query = $this->user()->notifications();

        if ($this->filter === 'unread') {
            $query->whereNull('read_at');
        }

        return $query->paginate(20);
    }

    public function getUnreadCount(): int
    {
        return $this->user()->unreadNotifications()->count();
    }

    /**
     * Title / body / first link of a stored notification (Filament format or a plain Laravel one).
     *
     * @return array{title: string, body: ?string, url: ?string, status: ?string}
     */
    public function present(DatabaseNotification $notification): array
    {
        $data = (array) $notification->data;
        $url = null;

        foreach ((array) ($data['actions'] ?? []) as $action) {
            if (is_array($action) && filled($action['url'] ?? null) && $this->isSafeUrl((string) $action['url'])) {
                $url = (string) $action['url'];
                break;
            }
        }

        return [
            'title' => trim(strip_tags((string) ($data['title'] ?? $data['subject'] ?? __('system.notifications.untitled')))),
            'body' => filled($data['body'] ?? $data['message'] ?? null) ? trim(strip_tags((string) ($data['body'] ?? $data['message']))) : null,
            'url' => $url,
            'status' => is_string($data['status'] ?? null) ? $data['status'] : null,
        ];
    }

    public function markRead(string $id): void
    {
        $this->own($id)?->markAsRead();
    }

    public function markUnread(string $id): void
    {
        $this->own($id)?->markAsUnread();
    }

    public function remove(string $id): void
    {
        $this->own($id)?->delete();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('markAllRead')
                ->label('Marchează toate ca citite')
                ->icon('heroicon-o-check')
                ->visible(fn (): bool => static::canAccess() && $this->getUnreadCount() > 0)
                ->action(function (): void {
                    abort_unless(static::canAccess(), 403);

                    $this->user()->unreadNotifications()->update(['read_at' => now()]);

                    Notification::make()->success()->title('Toate notificările au fost marcate ca citite.')->send();
                }),
            Action::make('deleteRead')
                ->label('Șterge notificările citite')
                ->icon('heroicon-o-trash')
                ->color('gray')
                ->visible(fn (): bool => static::canAccess() && $this->user()->readNotifications()->exists())
                ->requiresConfirmation()
                ->action(function (): void {
                    abort_unless(static::canAccess(), 403);

                    $this->user()->readNotifications()->delete();
                    $this->resetPage();

                    Notification::make()->success()->title('Notificările citite au fost șterse.')->send();
                }),
        ];
    }

    protected function own(string $id): ?DatabaseNotification
    {
        abort_unless(static::canAccess(), 403);

        // Scoped through the relation: another user's notification id simply resolves to null.
        return $this->user()->notifications()->whereKey($id)->first();
    }

    protected function user(): User
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        return $user;
    }

    protected function isSafeUrl(string $url): bool
    {
        return str_starts_with($url, '/') && ! str_starts_with($url, '//')
            || str_starts_with($url, rtrim((string) config('app.url'), '/').'/')
            || str_starts_with($url, url('/'));
    }
}
