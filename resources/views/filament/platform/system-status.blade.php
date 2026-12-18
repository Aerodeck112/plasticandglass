<x-filament-panels::page>
    @php
        $cell = 'padding:.45rem .6rem;vertical-align:top;';
        $row = 'border-bottom:1px solid rgba(127,127,127,.15);';
        $colors = ['ok' => 'success', 'warn' => 'warning', 'fail' => 'danger'];
        $labels = ['ok' => 'OK', 'warn' => 'Atenție', 'fail' => 'Eroare'];
        $failedJobs = $this->getFailedJobs();
        $cronRuns = $this->getCronRuns();
    @endphp

    <x-filament::section>
        <x-slot name="heading">Verificări</x-slot>
        <table style="width:100%;border-collapse:collapse;font-size:.88rem;">
            <tbody>
                @foreach ($this->getChecks() as $check)
                    <tr style="{{ $row }}">
                        <td style="{{ $cell }}width:7rem;min-width:5.5rem;white-space:nowrap;"><x-filament::badge :color="$colors[$check['status']]">{{ $labels[$check['status']] }}</x-filament::badge></td>
                        <td style="{{ $cell }}font-weight:600;">{{ $check['label'] }}</td>
                        <td style="{{ $cell }}">{{ $check['detail'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Informații server</x-slot>
        <table style="width:100%;border-collapse:collapse;font-size:.88rem;">
            <tbody>
                @foreach ($this->getInfo() as $label => $value)
                    <tr style="{{ $row }}"><td style="{{ $cell }}width:40%;opacity:.8;">{{ $label }}</td><td style="{{ $cell }}">{{ $value }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Cron – ultimele sarcini</x-slot>
        @if ($cronRuns->isEmpty())
            <p>Nu a fost înregistrată nicio sarcină programată. Verificați configurarea cron-ului (docs/INSTALLATION_CPANEL.md, pasul „Cron”).</p>
        @else
            <table style="width:100%;border-collapse:collapse;font-size:.82rem;">
                <tbody>
                    @foreach ($cronRuns as $run)
                        <tr style="{{ $row }}">
                            <td style="{{ $cell }}white-space:nowrap;">{{ $run->started_at?->timezone('Europe/Bucharest')->format('d.m.Y H:i:s') }}</td>
                            <td style="{{ $cell }}word-break:break-all;">{{ $run->command }}</td>
                            <td style="{{ $cell }}"><x-filament::badge :color="$run->status->getColor()">{{ $run->status->getLabel() }}</x-filament::badge></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <div style="margin-top:1rem;">
            @if ($this->webCronUrl)
                <p style="font-size:.85rem;">Adresa nouă (afișată o singură dată):</p>
                <p style="font-family:monospace;word-break:break-all;user-select:all;">{{ $this->webCronUrl }}</p>
            @endif
            {{ $this->regenerateWebCronAction }}
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Sarcini eșuate ({{ $failedJobs->count() }})</x-slot>
        @if ($failedJobs->isEmpty())
            <p>Nu există sarcini eșuate.</p>
        @else
            <table style="width:100%;border-collapse:collapse;font-size:.82rem;">
                <tbody>
                    @foreach ($failedJobs as $job)
                        <tr style="{{ $row }}" wire:key="job-{{ $job->uuid }}">
                            <td style="{{ $cell }}white-space:nowrap;">{{ \Illuminate\Support\Carbon::parse($job->failed_at)->timezone('Europe/Bucharest')->format('d.m.Y H:i') }}</td>
                            <td style="{{ $cell }}"><strong>{{ $job->name }}</strong><div style="opacity:.8;word-break:break-word;">{{ $job->error }}</div></td>
                            <td style="{{ $cell }}white-space:nowrap;">
                                <x-filament::link tag="button" wire:click="retryJob('{{ $job->uuid }}')">Reîncearcă</x-filament::link>
                                {{ ($this->deleteJobAction)(['uuid' => $job->uuid]) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Jurnal aplicație</x-slot>
        <x-slot name="description">Ultimele 200 de linii; parolele, token-urile, adresele de e-mail și numerele de telefon sunt mascate.</x-slot>
        <x-filament::button color="gray" size="sm" wire:click="toggleLog">{{ $this->showLog ? 'Ascunde jurnalul' : 'Afișează jurnalul' }}</x-filament::button>
        @if ($this->showLog)
            @php $lines = $this->getLogLines(); @endphp
            @if ($lines === [])
                <p style="margin-top:.75rem;">Jurnalul este gol.</p>
            @else
                <pre style="margin-top:.75rem;font-size:.72rem;max-height:30rem;overflow:auto;white-space:pre-wrap;word-break:break-word;">{{ implode("\n", $lines) }}</pre>
            @endif
        @endif
    </x-filament::section>
</x-filament-panels::page>
