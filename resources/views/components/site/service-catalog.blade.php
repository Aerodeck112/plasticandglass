@props(['services' => [], 'headingLevel' => 3])
{{-- Parts-catalogue style list: ruled rows instead of a wall of identical cards. --}}
<ul {{ $attributes->class('pg-catalog') }}>
    @foreach ($services as $service)
        <li class="pg-catalog__item">
            <a class="pg-catalog__row" href="{{ route('site.services.show', $service->slug) }}">
                <x-site.icon :name="\App\View\Site\Icons::forService($service)" class="pg-catalog__icon" />
                <span class="pg-catalog__body">
                    <span class="pg-h3 pg-catalog__title" role="heading" aria-level="{{ $headingLevel }}">{{ $service->title }}</span>
                    @if (filled($service->excerpt))
                        <span class="pg-catalog__text">{{ \Illuminate\Support\Str::limit(strip_tags($service->excerpt), 150) }}</span>
                    @endif
                </span>
                <x-site.icon name="arrow-right" class="pg-catalog__go" />
            </a>
        </li>
    @endforeach
</ul>
