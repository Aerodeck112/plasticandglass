<?php

namespace App\Filament\Resources\Growth\ProspectingRuns\Pages;

use App\Enums\RunTrigger;
use App\Filament\Resources\Growth\ProspectingRuns\ProspectingRunResource;
use App\Jobs\Growth\RunProspectingChunk;
use App\Models\ProspectSource;
use App\Services\Prospecting\CadenceChecker;
use App\Services\Prospecting\ProspectingPipeline;
use App\Services\Prospecting\ProspectingSettings;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListProspectingRuns extends ListRecords
{
    protected static string $resource = ProspectingRunResource::class;

    public function getSubheading(): ?string
    {
        $settings = app(ProspectingSettings::class);
        $cadence = app(CadenceChecker::class);

        if (! $settings->enabled()) {
            return 'Prospectarea automată este dezactivată (Creștere → Setări prospectare). Rulările manuale rămân disponibile.';
        }

        $next = $cadence->nextDueAt();

        return 'Prospectarea automată este activă, o dată la '.$settings->int('run_interval_hours', 2).' ore, noaptea. '
            .($next ? 'Următoarea rulare: după '.$next->timezone(config('app.timezone'))->format('d.m.Y H:i').'.' : 'Prima rulare va porni în noaptea următoare.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('runNow')->label('Rulează acum')->icon('heroicon-o-play')->color('primary')
                ->authorize(fn (): bool => ProspectingRunResource::userCan('approve'))
                ->requiresConfirmation()
                ->modalDescription(fn (): string => 'Se interoghează sursele active ('.ProspectSource::query()->enabled()->count().'), se verifică și se evaluează prospectele și se pregătesc ciorne de propuneri, în limitele configurate. Rularea se execută în fundal, în loturi scurte. Niciun mesaj nu este trimis.')
                ->action(function (): void {
                    abort_unless(ProspectingRunResource::userCan('approve'), 403);

                    $run = app(ProspectingPipeline::class)->start(RunTrigger::Manual);

                    if ($run === null) {
                        Notification::make()->title('O rulare este deja în curs.')->body('Așteptați încheierea ei înainte de a porni alta.')->warning()->send();

                        return;
                    }

                    RunProspectingChunk::dispatch($run->getKey());
                    audit('prospecting.run_started', $run, ['trigger' => 'manual']);

                    Notification::make()->title('Rularea nr. '.$run->getKey().' a fost pornită.')
                        ->body('Este procesată în fundal de sarcinile programate (cron); raportul apare aici la final.')->success()->send();
                }),
        ];
    }
}
