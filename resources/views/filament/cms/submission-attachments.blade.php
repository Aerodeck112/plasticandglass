{{-- Private attachments of a form submission: links go through the authorised download controller. --}}
@php /** @var \Illuminate\Support\Collection<int, \App\Models\Attachment> $attachments */ @endphp

@if ($attachments->isEmpty())
    <p style="font-size:0.875rem;opacity:.7;">Niciun fișier atașat.</p>
@else
    <ul style="font-size:0.875rem;margin:0;padding:0;list-style:none;">
        @foreach ($attachments as $attachment)
            <li style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:0.75rem;padding:0.5rem 0;border-top:1px solid rgba(128,128,128,.2);">
                <span style="min-width:0;">
                    <strong>{{ $attachment->original_name }}</strong>
                    <span style="opacity:.7;">· {{ $attachment->category_label }} · {{ number_format($attachment->size / 1024, 0, ',', '.') }} KB</span>
                </span>
                <x-filament::link :href="route('cms.attachments.download', $attachment)" icon="heroicon-o-arrow-down-tray">Descarcă</x-filament::link>
            </li>
        @endforeach
    </ul>
    <p style="margin-top:0.5rem;font-size:0.75rem;opacity:.7;">
        Fișierele sunt private: descărcarea este permisă doar utilizatorilor autorizați și este înregistrată în jurnalul de audit.
    </p>
@endif
