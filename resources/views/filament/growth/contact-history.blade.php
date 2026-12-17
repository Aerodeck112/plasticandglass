<div class="gr-stack">
    @include('filament.growth.partials.styles')

    <div class="gr-stats">
        <div class="gr-stat"><strong>{{ $contact->status->label() }}</strong><span>Stare</span></div>
        <div class="gr-stat"><strong>{{ $contact->consent_basis->label() }}</strong><span>Temei legal</span></div>
        <div class="gr-stat"><strong>{{ $contact->consent_at?->format('d.m.Y') ?? '–' }}</strong><span>Data temeiului</span></div>
        <div class="gr-stat"><strong>{{ $contact->unsubscribed_at?->format('d.m.Y H:i') ?? '–' }}</strong><span>Dezabonat la</span></div>
    </div>

    @if (filled($contact->consent_source))
        <p class="gr-muted">Sursa temeiului: {{ $contact->consent_source }}</p>
    @endif

    @if ($sends->isEmpty())
        <p class="gr-muted">Acest contact nu a fost inclus încă în nicio campanie.</p>
    @else
        <div class="gr-scroll">
            <table class="gr-table">
                <thead><tr><th>Campanie</th><th>Stare</th><th>Trimis</th><th>Deschis</th><th>Click</th><th>Detalii</th></tr></thead>
                <tbody>
                    @foreach ($sends as $send)
                        <tr>
                            <td>{{ $send->campaign?->name ?? '–' }}</td>
                            <td>{{ $send->status->label() }}</td>
                            <td>{{ $send->sent_at?->format('d.m.Y H:i') ?? '–' }}</td>
                            <td>{{ $send->opened_at?->format('d.m.Y H:i') ?? '–' }}</td>
                            <td>{{ $send->clicked_at?->format('d.m.Y H:i') ?? '–' }}</td>
                            <td>{{ $send->skip_reason ? \App\Services\EmailMarketing\RecipientEligibility::reasonLabel($send->skip_reason) : ($send->error ? \Illuminate\Support\Str::limit($send->error, 80) : '–') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
