<div class="gr-stack" x-data="{ mobile: false }">
    @include('filament.growth.partials.styles')

    <p><span class="gr-muted">Subiect:</span> <strong>{{ $subject }}</strong></p>

    <div class="gr-row">
        <x-filament::button type="button" size="sm" color="gray" x-on:click="mobile = false" x-bind:disabled="! mobile">Desktop</x-filament::button>
        <x-filament::button type="button" size="sm" color="gray" x-on:click="mobile = true" x-bind:disabled="mobile">Mobil</x-filament::button>
    </div>

    {{-- sandbox without allow-scripts: the previewed HTML can never run code in the admin session --}}
    <iframe class="gr-preview" x-bind:class="{ 'is-mobile': mobile }" sandbox="" referrerpolicy="no-referrer" title="Previzualizare e-mail" srcdoc="{{ $html }}"></iframe>

    <details>
        <summary class="gr-muted">Varianta text simplu</summary>
        <pre class="gr-log">{{ $text }}</pre>
    </details>
</div>
