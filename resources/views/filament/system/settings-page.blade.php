<x-filament-panels::page>
    <form wire:submit="save" class="fi-sc-form" style="display:grid;gap:1.5rem;">
        {{ $this->form }}

        <div>
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="save">
                {{ __('system.settings.save') }}
            </x-filament::button>
        </div>
    </form>

    @if (method_exists($this, 'getFooterView') && $this->getFooterView())
        @include($this->getFooterView())
    @endif
</x-filament-panels::page>
