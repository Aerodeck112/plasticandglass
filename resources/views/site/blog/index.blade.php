@php
    $title = $category ? __('site.blog.category_title', ['name' => $category->name]) : __('site.blog.title');
    $crumbs = $category
        ? [['label' => __('site.blog.title'), 'url' => route('site.blog.index')], ['label' => $category->name]]
        : [['label' => __('site.blog.title')]];
@endphp
<x-site.layout :title="$title" :description="$category?->description ?: __('site.blog.description')" :breadcrumbs="$crumbs"
    :noindex="$posts->currentPage() > 1 && $posts->isEmpty()">
    <x-site.page-hero :title="$title" :lead="$category?->description ?: __('site.blog.lead')" />
    <x-site.banner placement="blog" />
    <x-site.section>
        @if ($categories->count() > 1)
            <nav class="pg-filter" aria-label="{{ __('site.blog.categories') }}">
                <a class="pg-filter__item" href="{{ route('site.blog.index') }}" @if (! $category) aria-current="true" @endif>{{ __('site.blog.all') }}</a>
                @foreach ($categories as $cat)
                    <a class="pg-filter__item" href="{{ route('site.blog.index', ['categorie' => $cat->slug]) }}"
                        @if ($category?->id === $cat->id) aria-current="true" @endif>{{ $cat->name }}</a>
                @endforeach
            </nav>
        @endif
        @if ($posts->isEmpty())
            <div class="pg-empty">
                <p class="pg-lead">{{ __('site.blog.empty') }}</p>
                <div class="pg-actions"><a class="pg-btn pg-btn--ghost" href="{{ route('site.faq') }}">{{ __('site.nav.faq') }}</a></div>
            </div>
        @else
            <div class="pg-posts">
                @foreach ($posts as $post)
                    <x-site.post-card :post="$post" />
                @endforeach
            </div>
            {{ $posts->links('site.partials.pagination') }}
        @endif
    </x-site.section>
</x-site.layout>
