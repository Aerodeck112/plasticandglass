<div>
    @include('filament.crm.partials.styles')
    @if ($entries->isEmpty())
        <p class="crm-muted">Nu există modificări înregistrate.</p>
    @else
        <ul class="crm-timeline">
            @foreach ($entries as $entry)
                <li>
                    <strong>{{ $entry['title'] }}</strong>
                    <span class="crm-muted">· {{ $entry['at']?->format('d.m.Y H:i') }}@if ($entry['user']) · {{ $entry['user'] }}@endif</span>
                    @if ($entry['changes'])
                        <ul class="crm-changes">
                            @foreach ($entry['changes'] as $change)
                                <li style="padding:0;">{{ $change }}</li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
