<?php

namespace App\Filament\Resources\System\UserResource\Pages;

use App\Filament\Resources\System\UserResource;
use App\Models\User;
use App\Services\System\SessionManager;
use App\Services\System\UserAdministration;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

/**
 * Sistem → Utilizatori → Sesiuni active: IP, device, last activity; revoke one or all.
 */
class ManageUserSessions extends Page
{
    use InteractsWithRecord;

    protected static string $resource = UserResource::class;

    protected string $view = 'filament.system.sessions';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless($this->allowed(), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Sesiuni active – '.$this->getRecord()->name;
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
        return false;
    }

    public function revoke(string $key): void
    {
        abort_unless($this->allowed(), 403);

        $done = app(SessionManager::class)->revoke($this->user(), $key);

        Notification::make()
            ->status($done ? 'success' : 'warning')
            ->title($done ? __('system.sessions.revoked') : __('system.sessions.not_found'))
            ->send();
    }

    public function revokeAll(): void
    {
        abort_unless($this->allowed(), 403);

        $count = app(SessionManager::class)->revokeAll($this->user());

        Notification::make()->success()->title(__('system.sessions.revoked_all', ['count' => $count]))->send();
    }

    protected function user(): User
    {
        /** @var User $user */
        $user = $this->getRecord();

        return $user;
    }

    protected function allowed(): bool
    {
        $actor = UserResource::actor();

        return $actor !== null
            && UserResource::userCan('update')
            && app(UserAdministration::class)->canManage($actor, $this->user());
    }
}
