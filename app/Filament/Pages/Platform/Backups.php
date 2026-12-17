<?php

namespace App\Filament\Pages\Platform;

use App\Enums\BackupStatus;
use App\Enums\BackupTrigger;
use App\Enums\BackupType;
use App\Models\Backup;
use App\Platform\Backup\BackupManager;
use App\Platform\Backup\Destinations\DestinationFactory;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Throwable;
use UnitEnum;

/**
 * Sistem → Backup: create / verify / download / restore / delete backups and configure encryption,
 * schedule, retention and the external destination.
 *
 * Permissions: backups.view (page), backups.create (create, verify, download), backups.delete,
 * backups.restore (restore – typed confirmation), settings.manage (settings + connection test).
 */
class Backups extends Page
{
    protected string $view = 'filament.platform.backups';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-archive-box-arrow-down';

    protected static ?string $navigationLabel = 'Backup';

    protected static ?string $title = 'Backup și restaurare';

    protected static ?string $slug = 'platform/backups';

    protected static ?int $navigationSort = 80;

    public const SECRETS = ['encryption_password', 'ftp_password', 's3_secret_key'];

    public const PLAIN = [
        'schedule_enabled' => false, 'schedule_time' => '03:30', 'schedule_type' => 'full',
        'keep_daily' => 7, 'keep_weekly' => 4, 'keep_monthly' => 3, 'include_code' => false,
        'remote_driver' => '',
        'ftp_host' => '', 'ftp_port' => 21, 'ftp_username' => '', 'ftp_path' => '/', 'ftp_ssl' => true, 'ftp_passive' => true,
        's3_endpoint' => '', 's3_region' => 'us-east-1', 's3_bucket' => '', 's3_access_key' => '', 's3_prefix' => '', 's3_path_style' => true,
    ];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array{ok: bool, errors: list<string>, files: int, tables: int, filename: string}|null */
    public ?array $lastVerification = null;

    /** @var array{ok: bool, steps: list<string>, checks: list<string>, safety_backup: ?string, filename: string}|null */
    public ?array $lastRestore = null;

    public static function can(string $permission): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $user->can($permission);
    }

    public static function canAccess(): bool
    {
        return static::can('backups.view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->form->fill($this->loadState());
    }

    // ------------------------------------------------------------------------------------------
    // Listing / progress
    // ------------------------------------------------------------------------------------------

    /** @return Collection<int, Backup> */
    public function getBackups(): Collection
    {
        return Backup::query()->with('creator')->latest('id')->limit(100)->get();
    }

    public function hasRunning(): bool
    {
        return Backup::query()->where('status', BackupStatus::Running->value)->exists();
    }

    /** @return array{phase: string, percent: int}|null */
    public function progressOf(Backup $backup): ?array
    {
        return $backup->status === BackupStatus::Running ? app(BackupManager::class)->progress($backup) : null;
    }

    public function encryptionEnabled(): bool
    {
        return app(BackupManager::class)->encryptionEnabled();
    }

    public function remoteConfigured(): bool
    {
        return DestinationFactory::configured(app(Settings::class));
    }

    /**
     * Polled by the page while a backup is running: each call does one time-boxed slice of work, so
     * a manual backup finishes without CLI access, a queue worker or a long request.
     */
    public function tick(): void
    {
        abort_unless(static::can('backups.create'), 403);

        $manager = app(BackupManager::class);

        $backup = Backup::query()->where('status', BackupStatus::Running->value)->oldest('id')->first();

        if ($backup === null) {
            return;
        }

        if ($manager->advance($backup, (float) config('platform.backup.web_time_budget', 15))) {
            $backup->refresh();

            if ($backup->status === BackupStatus::Completed) {
                Notification::make()->success()->title('Copia de siguranță a fost creată.')->body($backup->filename)->send();
            } else {
                Notification::make()->danger()->title('Copia de siguranță a eșuat.')->body((string) $backup->error)->persistent()->send();
            }
        }
    }

    // ------------------------------------------------------------------------------------------
    // Actions
    // ------------------------------------------------------------------------------------------

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label('Creează backup acum')
                ->icon('heroicon-o-plus')
                ->visible(fn (): bool => static::can('backups.create'))
                ->disabled(fn (): bool => $this->hasRunning())
                ->modalHeading('Copie de siguranță nouă')
                ->modalDescription('Copia se creează în pași scurți; păstrați pagina deschisă până când starea devine „Finalizat”.')
                ->modalSubmitActionLabel('Pornește')
                ->schema([
                    Select::make('type')->label('Conținut')->required()->default(BackupType::Full->value)->native(false)->options([
                        BackupType::Full->value => 'Complet (bază de date + fișiere încărcate)',
                        BackupType::Database->value => 'Doar baza de date',
                        BackupType::Files->value => 'Doar fișierele încărcate',
                    ]),
                ])
                ->action(function (array $data): void {
                    abort_unless(static::can('backups.create'), 403);

                    if ($this->hasRunning()) {
                        Notification::make()->warning()->title('O copie de siguranță este deja în curs.')->send();

                        return;
                    }

                    $type = BackupType::tryFrom((string) ($data['type'] ?? '')) ?? BackupType::Full;
                    $backup = app(BackupManager::class)->start($type, BackupTrigger::Manual, Filament::auth()->id());

                    audit('backup.started', $backup, ['type' => $type->value]);
                    Notification::make()->info()->title('Copia de siguranță a pornit.')->send();
                }),
            Action::make('sync')
                ->label('Rescanează directorul')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn (): bool => static::can('backups.create'))
                ->action(function (): void {
                    abort_unless(static::can('backups.create'), 403);

                    $manager = app(BackupManager::class);
                    $manager->failStale();
                    $count = $manager->syncIndex();

                    Notification::make()->success()->title($count > 0 ? "{$count} arhive adăugate în listă." : 'Lista este la zi.')->send();
                }),
        ];
    }

    protected function resolveBackup(array $arguments): Backup
    {
        return Backup::query()->findOrFail((int) ($arguments['backup'] ?? 0));
    }

    public function verifyAction(): Action
    {
        return Action::make('verify')
            ->label('Verifică')
            ->icon('heroicon-o-shield-check')
            ->link()
            ->visible(fn (): bool => static::can('backups.create'))
            ->action(function (array $arguments): void {
                abort_unless(static::can('backups.create'), 403);

                $backup = $this->resolveBackup($arguments);
                $result = app(BackupManager::class)->verify($backup);
                $this->lastVerification = $result + ['filename' => (string) $backup->filename];

                audit('backup.verified', $backup, ['ok' => $result['ok']]);

                $result['ok']
                    ? Notification::make()->success()->title('Arhiva este integră.')->body("{$result['files']} fișiere, {$result['tables']} tabele verificate.")->send()
                    : Notification::make()->danger()->title('Arhiva NU a trecut verificarea.')->body(implode(' ', array_slice($result['errors'], 0, 3)))->persistent()->send();
            });
    }

    public function restoreAction(): Action
    {
        $word = (string) __('platform.backup.restore_confirm_word');

        return Action::make('restore')
            ->label('Restaurează')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->link()
            ->visible(fn (): bool => static::can('backups.restore'))
            ->modalHeading(fn (array $arguments): string => 'Restaurare din '.$this->resolveBackup($arguments)->filename)
            ->modalDescription('Baza de date și/sau fișierele încărcate vor fi ÎNLOCUITE cu conținutul acestei copii. Tot ce a fost introdus după data copiei se pierde. Înainte de restaurare se creează automat o copie de siguranță a stării actuale, iar site-ul intră în mentenanță pe durata operației.')
            ->modalSubmitActionLabel('Restaurează acum')
            ->schema([
                TextInput::make('confirmation')
                    ->label("Tastați {$word} pentru confirmare")
                    ->required()
                    ->autocomplete('off')
                    ->in([$word])
                    ->validationMessages(['in' => "Pentru confirmare trebuie tastat exact {$word}."]),
                Checkbox::make('understood')->label('Înțeleg că datele actuale vor fi înlocuite.')->accepted()
                    ->validationMessages(['accepted' => 'Confirmarea este obligatorie.']),
            ])
            ->action(function (array $data, array $arguments) use ($word): void {
                abort_unless(static::can('backups.restore'), 403);

                if (! hash_equals($word, (string) ($data['confirmation'] ?? ''))) {
                    Notification::make()->danger()->title('Confirmare incorectă – nu s-a restaurat nimic.')->send();

                    return;
                }

                $backup = $this->resolveBackup($arguments);
                $filename = (string) $backup->filename;
                $userId = Filament::auth()->id();

                try {
                    $result = app(BackupManager::class)->restore($backup, $userId);
                } catch (Throwable $e) {
                    report($e);
                    $this->lastRestore = ['ok' => false, 'steps' => [$e->getMessage()], 'checks' => [], 'safety_backup' => null, 'filename' => $filename];
                    Notification::make()->danger()->title('Restaurarea a eșuat.')->body($e->getMessage())->persistent()->send();

                    return;
                }

                $this->lastRestore = $result + ['filename' => $filename];

                $result['ok']
                    ? Notification::make()->success()->title('Restaurare încheiată.')->body('Verificați datele; copia stării anterioare: '.($result['safety_backup'] ?? '—'))->persistent()->send()
                    : Notification::make()->danger()->title('Restaurarea a eșuat.')->body(implode(' ', array_slice($result['steps'], -2)))->persistent()->send();
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')
            ->label('Șterge')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->link()
            ->visible(fn (): bool => static::can('backups.delete'))
            ->requiresConfirmation()
            ->modalHeading('Ștergeți copia de siguranță?')
            ->modalDescription('Fișierul arhivei este șters definitiv de pe server (copia de pe destinația externă, dacă există, rămâne).')
            ->action(function (array $arguments): void {
                abort_unless(static::can('backups.delete'), 403);

                $backup = $this->resolveBackup($arguments);
                audit('backup.deleted', $backup, ['filename' => $backup->filename]);
                app(BackupManager::class)->delete($backup);

                Notification::make()->success()->title('Copia de siguranță a fost ștearsă.')->send();
            });
    }

    // ------------------------------------------------------------------------------------------
    // Settings
    // ------------------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    protected function loadState(): array
    {
        $state = [];

        foreach (self::PLAIN as $name => $default) {
            $state[$name] = settings('backup.'.$name, $name === 'keep_daily' ? settings('backup.keep_last', $default) : $default);
        }

        // Secrets are write-only: never loaded into the component state.
        foreach (self::SECRETS as $name) {
            $state[$name] = null;
        }

        $state['encryption_password_clear'] = false;
        $state['remote_driver'] = (string) ($state['remote_driver'] ?? '');

        return $state;
    }

    public static function hasSecret(string $name): bool
    {
        return filled(settings('backup.'.$name));
    }

    public function form(Schema $schema): Schema
    {
        $secret = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->password()->autocomplete('new-password')->maxLength(500)
            ->placeholder(fn (): string => static::hasSecret($name) ? '•••••••• (salvată – lăsați gol pentru a o păstra)' : 'nesetată');

        return $schema->statePath('data')->disabled(fn (): bool => ! static::can('settings.manage'))->components([
            Section::make('Criptare')
                ->description('Cu o parolă setată, arhivele sunt criptate (XChaCha20-Poly1305, cheie derivată cu Argon2id) și includ fișierul .env. Fără parolă NU pot fi citite – păstrați parola într-un loc sigur, separat de server.')
                ->schema([
                    $secret('encryption_password', 'Parolă de criptare')->minLength(12)
                        ->helperText('Minimum 12 caractere. Copiile mai vechi rămân criptate cu parola de la momentul creării lor: după schimbare, ele pot fi restaurate doar repunând temporar parola veche.'),
                    Checkbox::make('encryption_password_clear')->label('Șterge parola (copiile viitoare vor fi NECRIPTATE)'),
                ]),
            Section::make('Programare și retenție')->schema([
                Grid::make(['default' => 1, 'sm' => 3])->schema([
                    Toggle::make('schedule_enabled')->label('Backup automat zilnic')->inline(false),
                    TextInput::make('schedule_time')->label('Ora (HH:MM)')->required()->regex('/^([01]\d|2[0-3]):[0-5]\d$/')->validationMessages(['regex' => 'Format: HH:MM (de exemplu 03:30).']),
                    Select::make('schedule_type')->label('Conținut')->native(false)->required()->options([
                        BackupType::Full->value => 'Complet', BackupType::Database->value => 'Doar baza de date', BackupType::Files->value => 'Doar fișierele',
                    ]),
                ]),
                Grid::make(['default' => 1, 'sm' => 3])->schema([
                    TextInput::make('keep_daily')->label('Copii zilnice păstrate')->numeric()->integer()->minValue(1)->maxValue(90)->required(),
                    TextInput::make('keep_weekly')->label('Copii săptămânale păstrate')->numeric()->integer()->minValue(0)->maxValue(52)->required(),
                    TextInput::make('keep_monthly')->label('Copii lunare păstrate')->numeric()->integer()->minValue(0)->maxValue(36)->required(),
                ]),
                Toggle::make('include_code')->label('Include și codul aplicației (app, config, resurse – fără vendor)')
                    ->helperText('De regulă nu este necesar: codul se reinstalează din arhiva versiunii. Mărește dimensiunea copiilor.'),
            ]),
            Section::make('Destinație externă')
                ->description('O copie păstrată doar pe același server nu protejează împotriva pierderii serverului. După creare, fiecare arhivă este trimisă și la destinația de mai jos.')
                ->schema([
                    Select::make('remote_driver')->label('Tip')->native(false)->live()->options(['' => 'Niciuna (doar local)'] + DestinationFactory::DRIVERS)->selectablePlaceholder(false),
                    Grid::make(['default' => 1, 'sm' => 2])->visible(fn (Get $get): bool => $get('remote_driver') === 'ftp')->schema([
                        TextInput::make('ftp_host')->label('Server FTP')->maxLength(255)->requiredIf('remote_driver', 'ftp'),
                        TextInput::make('ftp_port')->label('Port')->numeric()->integer()->minValue(1)->maxValue(65535),
                        TextInput::make('ftp_username')->label('Utilizator')->maxLength(255)->autocomplete('off'),
                        $secret('ftp_password', 'Parolă FTP'),
                        TextInput::make('ftp_path')->label('Director la distanță')->maxLength(500),
                        Toggle::make('ftp_ssl')->label('Conexiune criptată (FTPS explicit)')->inline(false),
                        Toggle::make('ftp_passive')->label('Mod pasiv')->inline(false),
                    ]),
                    Grid::make(['default' => 1, 'sm' => 2])->visible(fn (Get $get): bool => $get('remote_driver') === 's3')->schema([
                        TextInput::make('s3_endpoint')->label('Endpoint (gol pentru Amazon S3)')->url()->maxLength(500)->placeholder('https://…'),
                        TextInput::make('s3_region')->label('Regiune')->maxLength(100),
                        TextInput::make('s3_bucket')->label('Bucket')->maxLength(255)->requiredIf('remote_driver', 's3'),
                        TextInput::make('s3_prefix')->label('Prefix (director)')->maxLength(500),
                        TextInput::make('s3_access_key')->label('Cheie de acces')->maxLength(255)->autocomplete('off'),
                        $secret('s3_secret_key', 'Cheie secretă'),
                        Toggle::make('s3_path_style')->label('Adresare „path-style” (MinIO, Backblaze, Wasabi etc.)')->inline(false),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::can('settings.manage'), 403);

        $state = $this->form->getState();
        $settings = app(Settings::class);
        $changed = [];

        foreach (self::PLAIN as $name => $default) {
            if (! array_key_exists($name, $state)) {
                continue; // hidden (other driver) fields keep their stored values
            }

            $value = match (true) {
                is_bool($default) => (bool) $state[$name],
                is_int($default) => (int) $state[$name],
                default => trim((string) ($state[$name] ?? '')),
            };

            if ($settings->get('backup.'.$name) !== $value) {
                $settings->set('backup.'.$name, $value, false);
                $changed[] = $name;
            }
        }

        foreach (self::SECRETS as $name) {
            if ($name === 'encryption_password' && ! empty($state['encryption_password_clear'])) {
                $settings->setEncrypted('backup.encryption_password', null);
                $changed[] = 'encryption_password (ștearsă)';
            } elseif (filled($state[$name] ?? null)) {
                $settings->setEncrypted('backup.'.$name, (string) $state[$name]);
                $changed[] = $name.' (înlocuită)';
            }
        }

        if ($changed !== []) {
            // Names only – never values.
            audit('settings.updated', null, ['group' => 'backup', 'changed' => $changed]);
        }

        $this->form->fill($this->loadState());

        Notification::make()->success()->title('Setările de backup au fost salvate.')->send();
    }

    public function testDestination(): void
    {
        abort_unless(static::can('settings.manage'), 403);

        $settings = app(Settings::class);

        if (! DestinationFactory::configured($settings)) {
            Notification::make()->warning()->title('Salvați mai întâi o destinație externă.')->send();

            return;
        }

        try {
            $message = DestinationFactory::make($settings)->test();
            audit('backup.destination_tested', null, ['ok' => true]);
            Notification::make()->success()->title('Conexiune reușită.')->body($message)->send();
        } catch (Throwable $e) {
            audit('backup.destination_tested', null, ['ok' => false]);
            Notification::make()->danger()->title('Conexiunea a eșuat.')->body($e->getMessage())->persistent()->send();
        }
    }
}
