<x-filament-panels::page>
    <div class="pg-ai-admin">
        <div class="pg-ai-admin__row">
            @if ($configured)
                <x-filament::badge color="success">AI configurat și activ</x-filament::badge>
            @elseif ($hasCredentials)
                <x-filament::badge color="warning">Configurat, dar comutatorul general este oprit</x-filament::badge>
            @else
                <x-filament::badge color="gray">AI neconfigurat – aplicația rulează în modul fără AI</x-filament::badge>
            @endif
            <x-filament::badge :color="$hasKey ? 'success' : 'gray'">{{ $hasKey ? 'Cheie API salvată (criptat)' : 'Nicio cheie API salvată' }}</x-filament::badge>
        </div>

        <form wire:submit="save" class="pg-ai-admin">
            {{ $this->form }}

            <div class="pg-ai-admin__row">
                <x-filament::button type="submit" wire:loading.attr="disabled">Salvează setările</x-filament::button>
                <span class="pg-ai-admin__muted">„Testează conexiunea” folosește setările salvate.</span>
            </div>
        </form>
    </div>

    @include('filament.ai.partials.styles')
</x-filament-panels::page>
