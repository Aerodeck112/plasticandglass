<x-site.layout :title="$page?->title ?: __('site.contact.title')" :description="$page?->excerpt ?: __('site.contact.description')" :seo="$page"
    :breadcrumbs="[['label' => __('site.contact.title')]]">
    <x-site.page-hero :title="$page?->title ?: __('site.contact.title')" :lead="$page?->excerpt ?: __('site.contact.lead')" />
    <x-site.section>
        <div class="pg-split pg-split--form">
            <div class="pg-stack">
                <h2 class="pg-h3">{{ __('site.contact.details') }}</h2>
                <x-site.nap location="contact" />
                @if (! $site->addressLine() && ! $site->telHref() && ! $site->mailHref())
                    <p>{{ __('site.contact.no_details') }}</p>
                @endif
                @if ($page && filled($page->body))
                    <div class="pg-prose">{{ \App\View\Site\Html::clean($page->body) }}</div>
                @endif
            </div>
            <div class="pg-formbox">
                <h2 class="pg-h3">{{ __('site.contact.form_title') }}</h2>
                @if (view()->exists('forms.partials.contact'))
                    @include('forms.partials.contact')
                @else
                    <div class="pg-stack">
                        <p>{{ __('site.contact.form_fallback') }}</p>
                        <div class="pg-actions">
                            <a class="pg-btn" href="{{ $site->quoteUrl() }}">{{ __('site.cta.quote') }}</a>
                            <x-site.contact-actions location="contact" :ghost="true" />
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </x-site.section>
    @if ($site->addressLine() || $site->url('maps_embed_url') || $site->url('maps_url'))
        <x-site.section alt :title="__('site.contact.map_title')">
            <x-site.map class="pg-map--wide" />
        </x-site.section>
    @endif
</x-site.layout>
