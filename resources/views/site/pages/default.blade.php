<x-site.layout :title="$page->title" :description="$page->excerpt" :seo="$page" :breadcrumbs="[['label' => $page->title]]">
    <x-site.page-hero :title="$page->title" :lead="$page->excerpt" />
    <x-site.section>
        <div @class(['pg-page-body', 'pg-page-body--wide' => $page->template === 'wide'])>
            @include('site.partials.page-body')
        </div>
    </x-site.section>
    @if ($page->template === 'contact')
        <x-site.section alt :title="__('site.contact.title')">
            <div class="pg-split pg-split--map">
                <x-site.nap location="page" />
                <x-site.map />
            </div>
        </x-site.section>
    @endif
    <x-site.cta-band location="page_footer" />
</x-site.layout>
