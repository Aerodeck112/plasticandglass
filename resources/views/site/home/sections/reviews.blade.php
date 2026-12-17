{{-- Rendered only when published + verified testimonials exist (HomeController hides the section otherwise). --}}
@php $google = $site->url('google_reviews_url'); @endphp
<x-site.section id="recenzii" :title="$title" :subtitle="$subtitle">
    @if ($google)
        <x-slot:aside>
            <a class="pg-btn pg-btn--quiet" href="{{ $google }}" target="_blank" rel="noopener noreferrer" data-track="reviews_click" data-track-location="home_reviews">
                <span>{{ __('site.home.reviews.google') }}</span><x-site.icon name="external" />
            </a>
        </x-slot:aside>
    @endif
    <ul class="pg-quotes">
        @foreach ($data['testimonials'] as $testimonial)
            <li class="pg-quote">
                <blockquote>
                    <p>{{ $testimonial->content }}</p>
                </blockquote>
                <p class="pg-quote__by">
                    <strong>{{ $testimonial->author_name }}</strong>
                    @if ($testimonial->rating)
                        <span class="pg-data">{{ __('site.home.reviews.rating', ['n' => $testimonial->rating]) }}</span>
                    @endif
                    @if (filled($testimonial->source))
                        @php $src = \App\View\Site\Html::safeUrl($testimonial->source_url); @endphp
                        @if ($src && str_starts_with($src, 'http'))
                            <a class="pg-data" href="{{ $src }}" target="_blank" rel="noopener noreferrer nofollow">{{ $testimonial->source }}</a>
                        @else
                            <span class="pg-data">{{ $testimonial->source }}</span>
                        @endif
                    @endif
                </p>
            </li>
        @endforeach
    </ul>
</x-site.section>
