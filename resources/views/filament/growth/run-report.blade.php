<div class="gr-stack">
    @include('filament.growth.partials.styles')

    <div class="gr-stats">
        @foreach (array_keys(\App\Services\Prospecting\ProspectingPipeline::COUNTERS) as $key)
            <div class="gr-stat">
                <strong>{{ (int) ($stats[$key] ?? 0) }}</strong>
                <span>{{ __('growth.runs.stats.'.$key) }}</span>
            </div>
        @endforeach
        <div class="gr-stat">
            <strong>{{ number_format($cost, 4, ',', '.') }}</strong>
            <span>Cost AI estimat (USD)</span>
        </div>
    </div>

    @php($limits = array_filter((array) ($stats['limits_hit'] ?? []), 'is_string'))

    @if ($limits !== [])
        <div>
            <p><strong>Limite atinse</strong></p>
            <ul class="gr-list">
                @foreach ($limits as $limit)
                    <li><span class="gr-warn">!</span> {{ \Illuminate\Support\Facades\Lang::has('growth.runs.limits.'.$limit) ? __('growth.runs.limits.'.$limit) : $limit }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div>
        <p><strong>Jurnal</strong></p>
        @if (trim($log) === '')
            <p class="gr-muted">Jurnalul este gol.</p>
        @else
            <pre class="gr-log">{{ $log }}</pre>
        @endif
    </div>
</div>
