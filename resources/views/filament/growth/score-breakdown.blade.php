<div class="gr-stack">
    @include('filament.growth.partials.styles')

    @if ($breakdown === [])
        <p class="gr-muted">Scorul nu a fost încă calculat.</p>
    @else
        <div class="gr-scroll">
            <table class="gr-table">
                <thead>
                    <tr><th>Criteriu</th><th class="gr-num">Puncte</th><th></th><th>Explicație</th></tr>
                </thead>
                <tbody>
                    @foreach ($breakdown as $row)
                        @php
                            $points = (int) ($row['points'] ?? 0);
                            $max = max(1, (int) ($row['max'] ?? 1));
                        @endphp
                        <tr>
                            <td><strong>{{ $row['label'] ?? '' }}</strong></td>
                            <td class="gr-num">{{ $points }} / {{ (int) ($row['max'] ?? 0) }}</td>
                            <td><div class="gr-bar" role="presentation"><span style="width: {{ min(100, (int) round($points * 100 / $max)) }}%"></span></div></td>
                            <td>{{ $row['explanation'] ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div>
        <p><strong>Servicii relevante</strong></p>
        @if ($services === [])
            <p class="gr-muted">Niciun serviciu publicat nu a fost asociat cu domeniul companiei.</p>
        @else
            <ul class="gr-list">
                @foreach ($services as $service)
                    <li>{{ $service['title'] ?? '' }}</li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
