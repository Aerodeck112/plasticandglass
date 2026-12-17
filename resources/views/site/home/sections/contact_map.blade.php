<x-site.section id="contact" :title="$title" :subtitle="$subtitle">
    <div class="pg-split pg-split--map">
        <div class="pg-stack">
            @if (filled($content['text'] ?? null))
                <p class="pg-lead">{{ $content['text'] }}</p>
            @endif
            <x-site.nap location="home_contact" />
            <div class="pg-actions">
                <a class="pg-btn pg-btn--ghost" href="{{ route('site.contact') }}">{{ __('site.home.contact_map.cta') }}</a>
            </div>
        </div>
        <x-site.map />
    </div>
</x-site.section>
