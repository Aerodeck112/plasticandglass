<?php

namespace App\Filament\Pages\System\Settings;

use App\Models\Role;
use App\Services\System\NotificationRouter;
use App\Support\Permissions;
use App\Support\Settings;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TagsInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;

/**
 * Sistem → Setări → Notificări: which roles / extra addresses are notified for each event.
 * Read by other modules through App\Services\System\NotificationRouter.
 */
class NotificationSettings extends SettingsPage
{
    protected static ?string $navigationLabel = 'Notificări';

    protected static ?string $title = 'Setări – Notificări';

    protected static ?string $slug = 'system/settings/notifications';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bell-alert';

    public static function group(): string
    {
        return 'notifications';
    }

    /** Form field name of an event: "lead.created" + "roles" → "lead__created_roles". */
    public static function field(string $event, string $suffix): string
    {
        return substr(NotificationRouter::settingKey($event, $suffix), strlen('notifications.'));
    }

    public static function keys(): array
    {
        $keys = [];

        foreach (NotificationRouter::EVENTS as $event) {
            $keys[self::field($event, 'roles')] = [];
            $keys[self::field($event, 'emails')] = [];
        }

        return $keys;
    }

    public function loadState(): array
    {
        $router = app(NotificationRouter::class);
        $state = [];

        foreach (NotificationRouter::EVENTS as $event) {
            $state[self::field($event, 'roles')] = $router->rolesFor($event);
            $state[self::field($event, 'emails')] = $router->extraEmailsFor($event);
        }

        return $state;
    }

    protected function fields(): array
    {
        $roles = Role::query()->where('guard_name', Permissions::GUARD)->orderBy('id')->get()
            ->mapWithKeys(fn (Role $role): array => [$role->name => $role->display_name])->all();

        $sections = [];

        foreach (NotificationRouter::EVENTS as $event) {
            $sections[] = Section::make(NotificationRouter::label($event))->columns(2)->collapsible()->schema([
                CheckboxList::make(self::field($event, 'roles'))->label('Roluri notificate')->options($roles)->columns(2),
                TagsInput::make(self::field($event, 'emails'))->label('Adrese de e-mail suplimentare')
                    ->placeholder('adresa@domeniu.ro')
                    ->nestedRecursiveRules(['email:rfc', 'max:255'])
                    ->helperText('Apăsați Enter după fiecare adresă. Pot fi și adrese care nu au cont de utilizator.'),
            ]);
        }

        return $sections;
    }

    /**
     * Always store explicit arrays (an empty list is a decision: "nobody"), so defaults stop applying once saved.
     */
    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $settings = app(Settings::class);
        $router = app(NotificationRouter::class);
        $changed = [];

        foreach (NotificationRouter::EVENTS as $event) {
            $roles = array_values(array_filter((array) ($state[self::field($event, 'roles')] ?? []), 'is_string'));
            $emails = array_values(array_unique(array_map(fn ($e) => mb_strtolower(trim((string) $e)), (array) ($state[self::field($event, 'emails')] ?? []))));

            $rolesKey = NotificationRouter::settingKey($event, 'roles');
            $emailsKey = NotificationRouter::settingKey($event, 'emails');

            if (! $settings->exists($rolesKey) || $router->rolesFor($event) !== $roles) {
                $settings->set($rolesKey, $roles, false);
                $changed[] = $event.' (roluri)';
            }

            if ($router->extraEmailsFor($event) !== $emails) {
                $settings->set($emailsKey, $emails, false);
                $changed[] = $event.' (adrese)';
            }
        }

        if ($changed !== []) {
            audit('settings.updated', null, ['group' => 'notifications', 'changed' => $changed]);
        }

        $this->form->fill($this->loadState());

        Notification::make()->success()->title(__('system.settings.saved'))->send();
    }
}
