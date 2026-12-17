@php $founded = $site->founded(); @endphp
<x-site.layout :title="$page->title" :description="$page->excerpt" :seo="$page" :breadcrumbs="[['label' => $page->title]]">
    <x-site.page-hero :title="$page->title" :lead="$page->excerpt" scene="generic" />

    <x-site.section>
        <div class="pg-with-aside">
            <div class="pg-stack">@include('site.partials.page-body')</div>
            <aside class="pg-facts" aria-label="{{ __('site.about.facts_label') }}">
                @if ($founded && $site->yearsLabel())
                    <p class="pg-figure">
                        <strong>{{ $founded['years'] }}</strong>
                        <span>{{ __('site.about.years_caption', ['year' => $founded['year']]) }}</span>
                    </p>
                @endif
                <dl class="pg-facts__list">
                    @foreach ([
                        'legal_name' => __('site.about.legal_name'),
                        'cui' => __('site.about.cui'),
                        'reg_com' => __('site.about.reg_com'),
                    ] as $key => $label)
                        @if ($site->company($key))
                            <div><dt>{{ $label }}</dt><dd>{{ $site->company($key) }}</dd></div>
                        @endif
                    @endforeach
                    @if ($site->addressLine())
                        <div><dt>{{ __('site.contact.address') }}</dt><dd>{{ $site->addressLine() }}</dd></div>
                    @endif
                </dl>
            </aside>
        </div>
    </x-site.section>

    @if ($site->services()->isNotEmpty())
        <x-site.section alt :title="__('site.about.services_title')">
            <x-site.service-catalog :services="$site->services()" />
        </x-site.section>
    @endif

    <x-site.cta-band location="about_footer" />
</x-site.layout>
