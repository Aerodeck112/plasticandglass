<div class="gr-stack">
    @include('filament.growth.partials.styles')

    <div class="gr-stats">
        <div class="gr-stat"><strong>{{ $summary['recipients'] }}</strong><span>Contacte în campanie</span></div>
        <div class="gr-stat"><strong>{{ $summary['sent'] }}</strong><span>Trimise</span></div>
        <div class="gr-stat"><strong>{{ $summary['queued'] }}</strong><span>În coadă</span></div>
        <div class="gr-stat"><strong>{{ $summary['skipped'] }}</strong><span>Excluse</span></div>
        <div class="gr-stat"><strong>{{ $summary['failed'] }}</strong><span>Eșuate</span></div>
        <div class="gr-stat"><strong>{{ $summary['bounced'] }}</strong><span>Respinse</span></div>
        <div class="gr-stat"><strong>{{ $summary['opened'] }} ({{ number_format($summary['open_rate'], 1, ',', '.') }}%)</strong><span>Deschideri</span></div>
        <div class="gr-stat"><strong>{{ $summary['clicked'] }} ({{ number_format($summary['click_rate'], 1, ',', '.') }}%)</strong><span>Clickuri</span></div>
        <div class="gr-stat"><strong>{{ $summary['unsubscribed'] }}</strong><span>Dezabonări</span></div>
    </div>

    <p class="gr-muted">Deschiderile sunt orientative: multe programe de e-mail blochează sau preîncarcă imaginile.</p>

    @if (array_filter($summary['skipped_by_reason']) !== [])
        <div>
            <p><strong>Contacte excluse, pe motive</strong></p>
            <ul class="gr-list">
                @foreach ($summary['skipped_by_reason'] as $reason => $count)
                    <li><strong>{{ $count }}</strong> {{ \App\Services\EmailMarketing\RecipientEligibility::reasonLabel($reason) ?: 'Alt motiv' }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($timeline !== [])
        <div class="gr-scroll">
            <table class="gr-table">
                <thead><tr><th>Ziua</th><th class="gr-num">Trimise</th><th class="gr-num">Deschideri</th><th class="gr-num">Clickuri</th></tr></thead>
                <tbody>
                    @foreach ($timeline as $day => $row)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($day)->format('d.m.Y') }}</td>
                            <td class="gr-num">{{ $row['sent'] }}</td>
                            <td class="gr-num">{{ $row['opened'] }}</td>
                            <td class="gr-num">{{ $row['clicked'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
