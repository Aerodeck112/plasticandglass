<x-filament-panels::page>
    @include('filament.crm.partials.styles')

    @if ($this->plainToken)
        <x-filament::section heading="Tokenul a fost creat – copiați-l acum">
            <p class="crm-muted">Din motive de securitate tokenul este stocat doar ca amprentă (hash) și nu mai poate fi afișat ulterior.</p>
            <div class="crm-row" style="margin-top:.5rem;" x-data="{ copied: false }">
                <input type="text" readonly class="crm-input" style="width: 34rem; font-family: monospace;" value="{{ $this->plainToken }}"
                       x-ref="token" x-on:focus="$event.target.select()" aria-label="Token API">
                <button type="button" class="crm-link" style="background:none;border:0;cursor:pointer;"
                        x-on:click="navigator.clipboard.writeText($refs.token.value).then(() => copied = true)">
                    <span x-show="! copied">Copiază</span><span x-show="copied" x-cloak>Copiat</span>
                </button>
                <button type="button" class="crm-danger" wire:click="dismissToken">Am salvat tokenul – ascunde</button>
            </div>
        </x-filament::section>
    @endif

    {{ $this->table }}

    <p class="crm-muted">
        Adresa de bază a API-ului: <code>{{ url('/api/v1') }}</code> · antet: <code>Authorization: Bearer &lt;token&gt;</code>.
    </p>
</x-filament-panels::page>
