<?php

namespace App\Filament\Pages\System;

use App\Models\User;
use App\Services\System\SessionManager;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Sistem → Sesiunile mele: every signed-in user can see where their account is open and sign out other devices.
 * (Also linked from the user menu, next to the profile.)
 */
class MySessions extends Page
{
    protected string $view = 'filament.system.sessions';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-computer-desktop';

    protected static ?string $navigationLabel = 'Sesiunile mele';

    protected static ?string $title = 'Sesiunile mele';

    protected static ?string $slug = 'system/my-sessions';

    protected static ?int $navigationSort = 55;

    public static function canAccess(): bool
    {
        return Filament::auth()->user() instanceof User;
    }

    public function getSessions(): Collection
    {
        return app(SessionManager::class)->forUser($this->user());
    }

    public function isSupported(): bool
    {
        return app(SessionManager::class)->isSupported();
    }

    public function isOwn(): bool
    {
        return true;
    }

    public function revoke(string $key): void
    {
        $session = $this->getSessions()->first(fn (array $s): bool => hash_equals($s['key'], $key));

        if ($session && $session['is_current']) {
            Notification::make()->warning()->title(__('system.sessions.cannot_revoke_current'))->send();

            return;
        }

        $done = app(SessionManager::class)->revoke($this->user(), $key);

        Notification::make()
            ->status($done ? 'success' : 'warning')
            ->title($done ? __('system.sessions.revoked') : __('system.sessions.not_found'))
            ->send();
    }

    /** Signs out every OTHER device; the current session is kept. */
    public function revokeAll(): void
    {
        $count = app(SessionManager::class)->revokeAll($this->user(), exceptCurrent: true);

        Notification::make()->success()->title(__('system.sessions.revoked_all', ['count' => $count]))->send();
    }

    protected function user(): User
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        return $user;
    }
}
