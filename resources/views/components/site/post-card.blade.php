@props(['post', 'headingLevel' => 2])
<article {{ $attributes->class('pg-postcard') }}>
    <a class="pg-postcard__link" href="{{ route('site.blog.show', $post->slug) }}">
        @if ($post->coverMedia)
            <x-site.picture :media="$post->coverMedia" ratio="16x9" sizes="(min-width: 64em) 33vw, (min-width: 40em) 50vw, 100vw" />
        @endif
        <span class="pg-postcard__body">
            <span class="pg-data">
                @if ($post->published_at)<time datetime="{{ $post->published_at->toDateString() }}">{{ $post->published_at->format('d.m.Y') }}</time>@endif
                @if ($post->category) / {{ $post->category->name }}@endif
            </span>
            <span class="pg-h3" role="heading" aria-level="{{ $headingLevel }}">{{ $post->title }}</span>
            @if (filled($post->excerpt))
                <span class="pg-postcard__text">{{ \Illuminate\Support\Str::limit(strip_tags($post->excerpt), 160) }}</span>
            @endif
        </span>
    </a>
</article>
