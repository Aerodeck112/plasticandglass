<?php

namespace App\Filament\Pages\System\Settings;

use App\Support\Settings;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use UnitEnum;

/**
 * Base of every "Setări" page (Sistem → Setări generale). Backed by App\Support\Settings, gated by `settings.manage`.
 *
 * A page declares:
 *   - group():   settings group ("company", "mail", …),
 *   - keys():    form field name => default shown while nothing is stored (the setting key is "<group>.<name>"),
 *   - secrets(): names of encrypted, WRITE-ONLY fields. Their stored value is never loaded into the Livewire
 *                state, so it can never reach the browser; an empty input keeps the stored secret.
 *   - fields():  the Filament form components.
 */
abstract class SettingsPage extends Page
{
    protected string $view = 'filament.system.settings-page';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static bool $shouldRegisterNavigation = false;

    /** Order of the pages in the sub-navigation. */
    public const PAGES = [
        CompanySettings::class,
        SiteSettings::class,
        MailSettings::class,
        TrackingSettings::class,
        SecuritySettings::class,
        GdprSettings::class,
        CrmSettings::class,
        NotificationSettings::class,
    ];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    abstract public static function group(): string;

    /**
     * @return array<string, mixed> field name => default
     */
    abstract public static function keys(): array;

    /**
     * @return array<int, Component>
     */
    abstract protected function fields(): array;

    /**
     * @return array<string, string> field name => int|float|bool (applied before storing)
     */
    public static function casts(): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    public static function secrets(): array
    {
        return [];
    }

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $user->can('settings.manage');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->form->fill($this->loadState());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->fields())->statePath('data');
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->mutateBeforeSave($this->form->getState());
        $settings = app(Settings::class);
        $changed = [];

        foreach (array_keys(static::keys()) as $name) {
            if (! array_key_exists($name, $state)) {
                continue;
            }

            $key = static::group().'.'.$name;
            $value = $this->cast($name, $this->normalize($state[$name]));

            if ($this->normalize($settings->get($key)) !== $value || ! $settings->exists($key)) {
                $settings->set($key, $value, false);
                $changed[] = $name;
            }
        }

        foreach (static::secrets() as $name) {
            $key = static::group().'.'.$name;

            if (! empty($state[$name.'_clear'])) {
                $settings->setEncrypted($key, null);
                $changed[] = $name.' (șters)';
            } elseif (filled($state[$name] ?? null)) {
                $settings->setEncrypted($key, (string) $state[$name]);
                $changed[] = $name.' (înlocuit)';
            }
        }

        if ($changed !== []) {
            // Names only – values (and above all secrets) are never written to the audit log.
            audit('settings.updated', null, ['group' => static::group(), 'changed' => $changed]);
        }

        $this->afterSave();

        // Reload: clears the write-only inputs so a typed secret does not linger in the component state.
        $this->form->fill($this->loadState());

        Notification::make()->success()->title(__('system.settings.saved'))->send();
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function mutateBeforeSave(array $state): array
    {
        return $state;
    }

    protected function afterSave(): void {}

    /**
     * @return array<string, mixed>
     */
    #[Unexposed]
    public function loadState(): array
    {
        $state = [];

        foreach (static::keys() as $name => $default) {
            $state[$name] = settings(static::group().'.'.$name, $default);
        }

        // Secrets are deliberately absent: only "is one stored?" is known to the UI.
        foreach (static::secrets() as $name) {
            $state[$name] = null;
            $state[$name.'_clear'] = false;
        }

        return $state;
    }

    public static function hasSecret(string $name): bool
    {
        return filled(settings(static::group().'.'.$name));
    }

    /**
     * Write-only password input + "delete stored value" checkbox for an encrypted setting.
     *
     * @return array<int, Component>
     */
    protected function secretField(string $name, string $label): array
    {
        return [
            TextInput::make($name)
                ->label($label)
                ->password()
                ->autocomplete('new-password')
                ->maxLength(1000)
                ->placeholder(fn (): string => static::hasSecret($name) ? __('system.settings.secret_stored') : __('system.settings.secret_empty'))
                ->helperText(__('system.settings.secret_help')),
            Checkbox::make($name.'_clear')
                ->label(__('system.settings.secret_clear'))
                ->visible(fn (): bool => static::hasSecret($name)),
        ];
    }

    protected function cast(string $name, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return match (static::casts()[$name] ?? null) {
            'int' => (int) $value,
            'float' => round((float) str_replace(',', '.', (string) $value), 6),
            'bool' => (bool) $value,
            default => $value,
        };
    }

    protected function normalize(mixed $value): mixed
    {
        if (is_string($value)) {
            $value = trim($value);

            return $value === '' ? null : $value;
        }

        if (is_array($value)) {
            return $value === [] ? null : $value;
        }

        return $value;
    }

    /**
     * @return array<int, NavigationItem>
     */
    #[Unexposed]
    public function getSubNavigation(): array
    {
        $items = [];

        foreach (self::PAGES as $index => $page) {
            $items[] = NavigationItem::make($page::getNavigationLabel())
                ->icon($page::getNavigationIcon())
                ->url($page::getUrl())
                ->isActiveWhen(fn (): bool => static::class === $page)
                ->sort($index);
        }

        return $items;
    }
}
