@if ($paginator->hasPages())
<nav class="pg-pagination" aria-label="{{ __('site.a11y.pagination') }}">
    <ul>
        <li>
            @if ($paginator->onFirstPage())
                <span class="pg-iconbtn" aria-disabled="true"><x-site.icon name="arrow-left" /><span class="pg-visually-hidden">{{ __('site.pagination.prev') }}</span></span>
            @else
                <a class="pg-iconbtn" href="{{ $paginator->previousPageUrl() }}" rel="prev"><x-site.icon name="arrow-left" /><span class="pg-visually-hidden">{{ __('site.pagination.prev') }}</span></a>
            @endif
        </li>
        @foreach ($elements as $element)
            @if (is_string($element))
                <li><span class="pg-pagination__gap">…</span></li>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    <li>
                        @if ($page == $paginator->currentPage())
                            <span class="pg-pagination__page" aria-current="page"><span class="pg-visually-hidden">{{ __('site.pagination.page') }} </span>{{ $page }}</span>
                        @else
                            <a class="pg-pagination__page" href="{{ $url }}"><span class="pg-visually-hidden">{{ __('site.pagination.page') }} </span>{{ $page }}</a>
                        @endif
                    </li>
                @endforeach
            @endif
        @endforeach
        <li>
            @if ($paginator->hasMorePages())
                <a class="pg-iconbtn" href="{{ $paginator->nextPageUrl() }}" rel="next"><x-site.icon name="arrow-right" /><span class="pg-visually-hidden">{{ __('site.pagination.next') }}</span></a>
            @else
                <span class="pg-iconbtn" aria-disabled="true"><x-site.icon name="arrow-right" /><span class="pg-visually-hidden">{{ __('site.pagination.next') }}</span></span>
            @endif
        </li>
    </ul>
</nav>
@endif
