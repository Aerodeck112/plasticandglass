@php
    $crumbs = [['label' => __('site.blog.title'), 'url' => route('site.blog.index')], ['label' => $post->title]];
    $updated = $post->updated_at && $post->published_at && $post->updated_at->gt($post->published_at->copy()->addDay()) ? $post->updated_at : null;
@endphp
<x-site.layout :title="$post->title" :description="$post->excerpt" :seo="$post" :breadcrumbs="$crumbs" :image="$post->coverMedia" body-class="pg-page-article">
    <article>
        <x-site.page-hero :title="$post->title" :lead="$post->excerpt" :media="$post->coverMedia"
            :kicker="$post->category?->name">
            <ul class="pg-page-hero__meta">
                @if ($post->author)
                    <li class="pg-data">{{ __('site.blog.by', ['name' => $post->author->name]) }}</li>
                @endif
                @if ($post->published_at)
                    <li class="pg-data"><time datetime="{{ $post->published_at->toDateString() }}">{{ __('site.blog.published', ['date' => $post->published_at->format('d.m.Y')]) }}</time></li>
                @endif
                @if ($updated)
                    <li class="pg-data"><time datetime="{{ $updated->toDateString() }}">{{ __('site.blog.updated', ['date' => $updated->format('d.m.Y')]) }}</time></li>
                @endif
                <li class="pg-data">{{ trans_choice('site.blog.reading', $minutes, ['n' => $minutes]) }}</li>
            </ul>
        </x-site.page-hero>
        <x-site.section>
            <div class="pg-prose pg-prose--article">{{ \App\View\Site\Html::clean($post->body) }}</div>
        </x-site.section>
    </article>

    @if ($services->isNotEmpty())
        <x-site.section id="servicii" :title="__('site.blog.related_services')">
            <ul class="pg-linklist">
                @foreach ($services as $service)
                    <li><a href="{{ route('site.services.show', $service->slug) }}">
                        <x-site.icon :name="\App\View\Site\Icons::forService($service)" /><span>{{ $service->short_title ?: $service->title }}</span>
                    </a></li>
                @endforeach
            </ul>
        </x-site.section>
    @endif

    @if ($related->isNotEmpty())
        <x-site.section alt :title="__('site.blog.related')">
            <div class="pg-posts">
                @foreach ($related as $other)
                    <x-site.post-card :post="$other" :heading-level="3" />
                @endforeach
            </div>
        </x-site.section>
    @endif
    <x-site.cta-band location="article_footer" />
</x-site.layout>
