<x-site.layout :title="$page->title" :description="$page->excerpt" :seo="$page" :breadcrumbs="[['label' => $page->title]]" body-class="pg-page-legal">
    <x-site.page-hero :title="$page->title" :lead="$page->excerpt">
        <p class="pg-data">{{ __('site.legal.updated', ['date' => ($page->updated_at ?? now())->format('d.m.Y')]) }}</p>
    </x-site.page-hero>
    <x-site.section>
        <div class="pg-legal">
            @if ($showLegalNotice)
                {{-- Admin preview only – never rendered for the public. --}}
                <div class="pg-alert pg-alert--warning" role="note">
                    <p class="pg-alert__title">{{ __('site.legal.review_title') }}</p>
                    <p>{{ __('site.legal.review_text') }}</p>
                </div>
            @endif
            <div class="pg-legal__body">
                @include('site.partials.page-body')
            </div>
            <aside class="pg-legal__aside pg-no-print">
                <button class="pg-btn pg-btn--ghost pg-btn--sm" type="button" data-pg-print hidden>{{ __('site.legal.print') }}</button>
                @php $legal = collect($site->legalLinks())->reject(fn ($l) => $l['external'] ?? false); @endphp
                @if ($legal->count() > 1)
                    <nav aria-label="{{ __('site.legal.other_documents') }}">
                        <p class="pg-footer__subtitle">{{ __('site.footer.legal') }}</p>
                        <ul class="pg-legal__links">
                            @foreach ($legal as $link)
                                <li><a href="{{ $link['url'] }}" @if (url($link['url']) === url()->current()) aria-current="page" @endif>{{ $link['label'] }}</a></li>
                            @endforeach
                        </ul>
                    </nav>
                @endif
            </aside>
        </div>
    </x-site.section>
</x-site.layout>
