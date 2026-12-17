<x-site.layout :title="__('site.faq.title')" :description="__('site.faq.description')" :breadcrumbs="[['label' => __('site.faq.title')]]">
    <x-site.page-hero :title="__('site.faq.title')" :lead="__('site.faq.lead')" />
    <x-site.section>
        @if ($total === 0)
            <div class="pg-empty">
                <p class="pg-lead">{{ __('site.faq.empty') }}</p>
                <div class="pg-actions"><a class="pg-btn" href="{{ route('site.contact') }}">{{ __('site.nav.contact') }}</a></div>
            </div>
        @else
            <div class="pg-faqpage" data-pg-module="faq-search">
                <div class="pg-faqpage__tools">
                    <div class="pg-field pg-faqpage__search" hidden data-faq-searchbox>
                        <label class="pg-label" for="faq-q">{{ __('site.faq.search_label') }}</label>
                        <div class="pg-searchinput">
                            <x-site.icon name="search" />
                            <input class="pg-input" type="search" id="faq-q" autocomplete="off" placeholder="{{ __('site.faq.search_placeholder') }}" data-faq-input>
                        </div>
                        <p class="pg-hint" role="status" aria-live="polite" data-faq-count
                            data-all="{{ trans_choice('site.faq.count', $total, ['n' => $total]) }}"
                            data-some="{{ __('site.faq.count_some', ['n' => ':n', 'total' => $total]) }}"
                            data-none="{{ __('site.faq.count_none') }}">{{ trans_choice('site.faq.count', $total, ['n' => $total]) }}</p>
                    </div>
                    @if ($groups->count() > 1)
                        <nav aria-label="{{ __('site.faq.groups') }}">
                            <ul class="pg-faqpage__groups">
                                @foreach ($groups as $name => $items)
                                    <li><a href="#faq-{{ \Illuminate\Support\Str::slug($name ?: 'general') }}">{{ $name ?: __('site.faq.general') }}</a></li>
                                @endforeach
                            </ul>
                        </nav>
                    @endif
                </div>
                <div class="pg-faqpage__list">
                    @foreach ($groups as $name => $items)
                        <section class="pg-faqpage__group" id="faq-{{ \Illuminate\Support\Str::slug($name ?: 'general') }}" data-faq-group>
                            <h2 class="pg-h3">{{ $name ?: __('site.faq.general') }}</h2>
                            <x-site.faq-list :faqs="$items" />
                        </section>
                    @endforeach
                    <p class="pg-empty" hidden data-faq-empty>{{ __('site.faq.count_none') }}</p>
                </div>
            </div>
        @endif
    </x-site.section>
    <x-site.cta-band :title="__('site.faq.band_title')" :text="__('site.faq.band_text')" location="faq_footer" />
</x-site.layout>
