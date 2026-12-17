<x-filament-panels::page>
    @include('filament.growth.partials.styles')

    @if ($this->result)
        <x-filament::section heading="Rezultatul ultimului import">
            <div class="gr-stats">
                <div class="gr-stat"><strong>{{ $this->result['created'] }}</strong><span>Prospecte noi</span></div>
                <div class="gr-stat"><strong>{{ $this->result['duplicates'] }}</strong><span>Duplicate ignorate</span></div>
                <div class="gr-stat"><strong>{{ $this->result['invalid'] }}</strong><span>Rânduri invalide</span></div>
                <div class="gr-stat"><strong>{{ $this->result['dropped_emails'] }}</strong><span>Adrese nominale ignorate</span></div>
            </div>
        </x-filament::section>
    @endif

    <form wire:submit="{{ $this->importToken ? 'import' : 'analyze' }}" class="gr-stack">
        {{ $this->form }}

        @if ($this->importToken)
            @php($preview = $this->preview())

            @if ($preview)
                <x-filament::section heading="3. Previzualizare">
                    <p class="gr-muted">
                        {{ $preview['valid'] }} rânduri valide, {{ $preview['invalid'] }} invalide (nu se importă).
                        @if ($preview['truncated']) Fișierul depășește limita; rândurile în plus au fost ignorate. @endif
                        Sunt afișate primele 20 de rânduri.
                    </p>
                    <div class="gr-scroll">
                        <table class="gr-table">
                            <thead>
                                <tr><th>Linia</th><th>Denumire</th><th>CUI</th><th>Localitate</th><th>Site web</th><th>E-mail general</th><th>Validare</th></tr>
                            </thead>
                            <tbody>
                                @foreach (array_slice($preview['rows'], 0, 20) as $row)
                                    <tr>
                                        <td>{{ $row['line'] }}</td>
                                        <td>{{ $row['data']['company_name'] ?? '–' }}</td>
                                        <td>{{ $row['data']['cui'] ?? '–' }}</td>
                                        <td>{{ $row['data']['locality'] ?? '–' }}</td>
                                        <td>{{ $row['data']['website'] ?? '–' }}</td>
                                        <td>{{ $row['data']['general_email'] ?? '–' }}</td>
                                        <td>
                                            @if ($row['errors'] === [])
                                                <span class="gr-ok">Valid</span>
                                            @else
                                                <span class="gr-bad">{{ implode(' ', $row['errors']) }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            @else
                <p class="gr-bad">Sesiunea de import a expirat. Reluați încărcarea fișierului.</p>
            @endif

            <div class="gr-row">
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="import">Importă prospectele valide</x-filament::button>
                <x-filament::button type="button" color="gray" wire:click="restart">Alt fișier</x-filament::button>
            </div>
        @else
            <div>
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="analyze">Analizează fișierul</x-filament::button>
            </div>
        @endif
    </form>
</x-filament-panels::page>
