<?php

namespace App\Filament\Pages\Platform;

use App\Models\UpdateLog;
use App\Platform\Support\EnvWriter;
use App\Platform\Update\UpdateException;
use App\Platform\Update\Updater;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;
use UnitEnum;

/**
 * Sistem → Actualizări: upload a signed update package, review it, apply it step by step, roll back.
 *
 * Permissions: updates.view (page, history), updates.install (everything that changes something).
 * The long-running work is NOT done by Livewire: the page's small runner calls
 * POST /admin/platform/update/step in a loop (UpdateStepController), one short step per request.
 */
class Updates extends Page
{
    protected string $view = 'filament.platform.updates';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-circle';

    protected static ?string $navigationLabel = 'Actualizări';

    protected static ?string $title = 'Actualizări';

    protected static ?string $slug = 'platform/updates';

    protected static ?int $navigationSort = 81;

    /** Shown exactly once after "enable emergency rollback" (only its hash is stored). */
    public ?string $emergencyToken = null;

    public static function can(string $permission): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $user->can($permission);
    }

    public static function canAccess(): bool
    {
        return static::can('updates.view');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public static function incomingDirectory(): string
    {
        return (string) config('platform.update.directory').'/incoming';
    }

    public static function emergencyTokenPath(): string
    {
        return storage_path('app/emergency-rollback.token');
    }

    // ------------------------------------------------------------------------------------------
    // Data for the view
    // ------------------------------------------------------------------------------------------

    /** @return array<string, mixed>|null staged or running update */
    public function getCurrent(): ?array
    {
        return app(Updater::class)->current();
    }

    /** @return array<string, mixed>|null */
    public function getRollbackCandidate(): ?array
    {
        return app(Updater::class)->lastCompleted();
    }

    /** @return Collection<int, UpdateLog> */
    public function getHistory(): Collection
    {
        return UpdateLog::query()->with('performer')->latest('id')->limit(30)->get();
    }

    /** @return list<array{name: string, size: int}> packages placed on the server by FTP / File Manager */
    public function getIncoming(): array
    {
        $out = [];

        foreach (glob(static::incomingDirectory().'/*.zip') ?: [] as $file) {
            if (is_file($file) && ! is_link($file)) {
                $out[] = ['name' => basename($file), 'size' => (int) filesize($file)];
            }
        }

        return $out;
    }

    public function getChangelogHtml(): string
    {
        $path = base_path('CHANGELOG.md');

        if (! is_file($path)) {
            return '';
        }

        return Str::markdown(Str::limit((string) file_get_contents($path), 60000, "\n…"), ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    public function emergencyEnabled(): bool
    {
        return is_file(static::emergencyTokenPath());
    }

    public function signatureRequired(): bool
    {
        return config('platform.allow_unsigned_updates', false) !== true;
    }

    // ------------------------------------------------------------------------------------------
    // Actions
    // ------------------------------------------------------------------------------------------

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label('Încarcă pachet de actualizare')
                ->icon('heroicon-o-arrow-up-tray')
                ->visible(fn (): bool => static::can('updates.install'))
                ->disabled(fn (): bool => ($this->getCurrent()['status'] ?? null) === 'running')
                ->modalDescription('Fișierul plasticandglass-update-….zip primit de la producător. Pachetul este doar verificat (semnătură, sume de control, compatibilitate); nimic nu se instalează înainte de confirmare.')
                ->modalSubmitActionLabel('Verifică pachetul')
                ->schema([
                    FileUpload::make('package')
                        ->label('Pachet (.zip)')
                        ->required()
                        ->storeFiles(false)
                        ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed', 'application/octet-stream'])
                        ->maxSize(12 * 1024)
                        ->helperText('Maximum 12 MB prin încărcare din browser. Pachetele mai mari se copiază prin File Manager/FTP în storage/app/private/updates/incoming și apar apoi mai jos în pagină.'),
                ])
                ->action(function (array $data): void {
                    abort_unless(static::can('updates.install'), 403);

                    $file = $data['package'] ?? null;
                    $file = is_array($file) ? reset($file) : $file;

                    if (! $file instanceof UploadedFile) {
                        Notification::make()->danger()->title('Fișierul nu a putut fi citit.')->send();

                        return;
                    }

                    $this->stagePath((string) $file->getRealPath());
                }),
        ];
    }

    public function stageIncoming(int $index): void
    {
        abort_unless(static::can('updates.install'), 403);

        // Addressed by position in the server-side listing: no client-supplied path or file name is used.
        $match = $this->getIncoming()[$index] ?? null;

        if ($match === null) {
            Notification::make()->danger()->title('Pachetul nu a fost găsit pe server.')->send();

            return;
        }

        if ($this->stagePath(static::incomingDirectory().'/'.$match['name'])) {
            @unlink(static::incomingDirectory().'/'.$match['name']);
        }
    }

    protected function stagePath(string $path): bool
    {
        try {
            $state = app(Updater::class)->stage($path, Filament::auth()->id());
        } catch (Throwable $e) {
            if (! $e instanceof UpdateException) {
                report($e);
            }

            Notification::make()->danger()->title('Pachet respins')->body($e->getMessage())->persistent()->send();

            return false;
        }

        Notification::make()->success()->title('Pachet verificat')->body("Versiunea {$state['to_version']} este pregătită. Citiți rezumatul și confirmați instalarea.")->send();

        return true;
    }

    public function discard(): void
    {
        abort_unless(static::can('updates.install'), 403);

        $current = $this->getCurrent();

        if ($current !== null && $current['status'] === 'staged') {
            app(Updater::class)->discard($current['id']);
            audit('update.discarded', null, ['to' => $current['to_version']]);
            Notification::make()->success()->title('Pachetul a fost eliminat. Nu s-a modificat nimic.')->send();
        }
    }

    public function installAction(): Action
    {
        return Action::make('install')
            ->label('Instalează actualizarea')
            ->icon('heroicon-o-play')
            ->color('warning')
            ->visible(fn (): bool => static::can('updates.install') && ($this->getCurrent()['status'] ?? null) === 'staged')
            ->requiresConfirmation()
            ->modalHeading(fn (): string => 'Instalați versiunea '.($this->getCurrent()['to_version'] ?? '').'?')
            ->modalDescription('Se creează automat o copie de siguranță a bazei de date, site-ul intră în mentenanță câteva minute, apoi fișierele și baza de date sunt actualizate. Dacă un pas eșuează, versiunea actuală este readusă automat. Nu închideți pagina până la final.')
            ->modalSubmitActionLabel('Da, instalează')
            ->action(function (): void {
                abort_unless(static::can('updates.install'), 403);

                $current = $this->getCurrent();

                if ($current === null || $current['status'] !== 'staged') {
                    Notification::make()->danger()->title('Pachetul nu mai este disponibil.')->send();

                    return;
                }

                try {
                    app(Updater::class)->confirm($current['id'], Filament::auth()->id());
                } catch (Throwable $e) {
                    Notification::make()->danger()->title('Actualizarea nu a putut porni')->body($e->getMessage())->persistent()->send();
                }
                // The view now renders the runner, which drives the steps.
            });
    }

    public function rollbackAction(): Action
    {
        $word = (string) __('platform.update.rollback_confirm_word');

        return Action::make('rollback')
            ->label('Rollback la versiunea anterioară')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->visible(fn (): bool => static::can('updates.install') && $this->getRollbackCandidate() !== null && $this->getCurrent() === null)
            ->modalHeading(fn (): string => 'Reveniți la versiunea '.($this->getRollbackCandidate()['from_version'] ?? '').'?')
            ->modalDescription('Fișierele înlocuite de ultima actualizare sunt readuse. Dacă alegeți și baza de date, aceasta revine la starea dinaintea actualizării: tot ce a fost introdus de atunci se pierde (se păstrează însă o copie „pre-rollback” în lista de backup).')
            ->modalSubmitActionLabel('Pornește rollback-ul')
            ->schema([
                Checkbox::make('database')->label('Restaurează și baza de date dinaintea actualizării')->default(true)
                    ->helperText('Debifați doar dacă actualizarea nu a modificat structura bazei de date și doriți să păstrați datele introduse între timp.'),
                TextInput::make('confirmation')->label("Tastați {$word} pentru confirmare")->required()->autocomplete('off')->in([$word])
                    ->validationMessages(['in' => "Pentru confirmare trebuie tastat exact {$word}."]),
            ])
            ->action(function (array $data) use ($word): void {
                abort_unless(static::can('updates.install'), 403);

                if (! hash_equals($word, (string) ($data['confirmation'] ?? ''))) {
                    Notification::make()->danger()->title('Confirmare incorectă – nu s-a modificat nimic.')->send();

                    return;
                }

                try {
                    app(Updater::class)->rollbackLast(Filament::auth()->id(), (bool) ($data['database'] ?? true));
                } catch (Throwable $e) {
                    Notification::make()->danger()->title('Rollback-ul nu a putut porni')->body($e->getMessage())->persistent()->send();
                }
            });
    }

    public function enableEmergencyAction(): Action
    {
        return Action::make('enableEmergency')
            ->label('Activează rollback-ul de urgență')
            ->icon('heroicon-o-lifebuoy')
            ->color('gray')
            ->visible(fn (): bool => static::can('updates.install') && ! $this->emergencyEnabled())
            ->requiresConfirmation()
            ->modalHeading('Activați scriptul de rollback de urgență?')
            ->modalDescription('Se generează un cod de unică folosință pentru /emergency-rollback.php. Notați-l înainte de a instala o actualizare: cu el puteți readuce versiunea anterioară chiar dacă panoul de administrare nu mai pornește. Dezactivați-l după ce actualizarea a fost verificată.')
            ->action(function (): void {
                abort_unless(static::can('updates.install'), 403);

                $token = Str::lower(Str::random(40));
                EnvWriter::atomicWrite(static::emergencyTokenPath(), 'sha256:'.hash('sha256', $token)."\n", 0600);
                @unlink(storage_path('app/emergency-rollback.attempts'));
                $this->emergencyToken = $token;

                audit('update.emergency_enabled');
            });
    }

    public function disableEmergency(): void
    {
        abort_unless(static::can('updates.install'), 403);

        @unlink(static::emergencyTokenPath());
        @unlink(storage_path('app/emergency-rollback.attempts'));
        $this->emergencyToken = null;

        audit('update.emergency_disabled');
        Notification::make()->success()->title('Rollback-ul de urgență a fost dezactivat.')->send();
    }
}
