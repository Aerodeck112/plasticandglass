<?php

namespace App\Filament\Pages\Platform;

use App\Models\CronRun;
use App\Platform\Cron\WebCron;
use App\Platform\Health\LogTail;
use App\Platform\Health\SystemHealth;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Sistem → Stare sistem: versions, PHP limits, disk usage, queue backlog, cron heartbeat, failed jobs
 * (retry / delete), masked log tail and the platform checks. Gated by `settings.manage` (there is no
 * dedicated permission module for system diagnostics).
 */
class SystemStatus extends Page
{
    protected string $view = 'filament.platform.system-status';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static ?string $navigationLabel = 'Stare sistem';

    protected static ?string $title = 'Stare sistem';

    protected static ?string $slug = 'platform/status';

    protected static ?int $navigationSort = 82;

    public bool $showLog = false;

    /** Shown once after regenerating the web-cron secret (only its hash is stored). */
    public ?string $webCronUrl = null;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $user->can('settings.manage');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    /** @return list<array{key: string, label: string, status: string, detail: string}> */
    public function getChecks(): array
    {
        return app(SystemHealth::class)->checks();
    }

    /** @return array<string, string> */
    public function getInfo(): array
    {
        return app(SystemHealth::class)->info();
    }

    /** @return Collection<int, CronRun> */
    public function getCronRuns(): Collection
    {
        return CronRun::query()->where('command', '!=', 'schedule:heartbeat')->latest('id')->limit(15)->get();
    }

    /** @return Collection<int, object> */
    public function getFailedJobs(): Collection
    {
        return DB::table('failed_jobs')->orderByDesc('id')->limit(50)->get(['id', 'uuid', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(function (object $job): object {
                $payload = json_decode((string) $job->payload, true);
                $job->name = (string) ($payload['displayName'] ?? 'necunoscut');
                $job->error = LogTail::mask(Str::limit((string) strtok((string) $job->exception, "\n"), 300));
                unset($job->payload, $job->exception);

                return $job;
            });
    }

    /** @return list<string> */
    public function getLogLines(): array
    {
        return $this->showLog ? app(LogTail::class)->tail(200) : [];
    }

    public function toggleLog(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->showLog = ! $this->showLog;

        if ($this->showLog) {
            audit('system.log_viewed');
        }
    }

    public function retryJob(string $uuid): void
    {
        abort_unless(static::canAccess(), 403);

        if (! Str::isUuid($uuid) || ! DB::table('failed_jobs')->where('uuid', $uuid)->exists()) {
            Notification::make()->danger()->title('Sarcina nu a fost găsită.')->send();

            return;
        }

        Artisan::call('queue:retry', ['id' => [$uuid]]);
        audit('system.failed_job_retried', null, ['uuid' => $uuid]);
        Notification::make()->success()->title('Sarcina a fost repusă în coadă.')->send();
    }

    public function deleteJobAction(): Action
    {
        return Action::make('deleteJob')
            ->label('Șterge')
            ->color('danger')
            ->link()
            ->requiresConfirmation()
            ->modalHeading('Ștergeți sarcina eșuată?')
            ->action(function (array $arguments): void {
                abort_unless(static::canAccess(), 403);

                $uuid = (string) ($arguments['uuid'] ?? '');

                if (Str::isUuid($uuid) && DB::table('failed_jobs')->where('uuid', $uuid)->delete()) {
                    audit('system.failed_job_deleted', null, ['uuid' => $uuid]);
                    Notification::make()->success()->title('Sarcina eșuată a fost ștearsă.')->send();
                }
            });
    }

    public function regenerateWebCronAction(): Action
    {
        return Action::make('regenerateWebCron')
            ->label('Generează o adresă nouă de cron web')
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('Adresa veche încetează să funcționeze imediat. Noua adresă este afișată o singură dată: copiați-o în serviciul de cron extern.')
            ->action(function (): void {
                abort_unless(static::canAccess(), 403);

                $secret = Str::random(48);
                app(WebCron::class)->storeSecret($secret);
                $this->webCronUrl = url('/cron/'.$secret);
                audit('system.web_cron_secret_regenerated');
            });
    }
}
