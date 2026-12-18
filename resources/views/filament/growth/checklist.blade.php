<div class="gr-stack">
    @include('filament.growth.partials.styles')

    <ul class="gr-list">
        @foreach ($items as $item)
            <li>
                <span class="{{ ['ok' => 'gr-ok', 'warning' => 'gr-warn', 'blocker' => 'gr-bad'][$item['status']] ?? 'gr-muted' }}">{{ __('growth.checklist.status.'.$item['status']) }}</span>
                <strong>{{ $item['label'] }}</strong>
                <span>{{ $item['message'] }}</span>
            </li>
        @endforeach
    </ul>

    @unless ($withDns)
        <p class="gr-muted">Verificarea SPF / DKIM / DMARC a domeniului expeditor se face la cerere: „Mai multe” → „Verifică SPF / DKIM / DMARC”.</p>
    @endunless
</div>
