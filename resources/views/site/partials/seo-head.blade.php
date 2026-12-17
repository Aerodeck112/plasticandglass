{{--
    SEO <head> block (SEO module). Included by <x-site.layout> with:
      $title, $description   fallbacks from the page
      $seo                   model using HasSeo (Page, Service, Post, PortfolioItem) or null
      $breadcrumbs           [['label' => …, 'url' => …], …]
      $noindex               bool (previews, thin system pages)
      $image                 optional Media for og:image
    Optional, via view()->share('seoOptions', [...]) or @include data: type, faqs, images, has_next_page.
    Prints <title>; the layout must not print another one.
--}}
@php
    $pgSeo = app(\App\Services\Seo\SeoService::class)->make(request(), $seo ?? null, array_merge([
        'title' => $title ?? null,
        'description' => $description ?? null,
        'breadcrumbs' => $breadcrumbs ?? [],
        'noindex' => (bool) ($noindex ?? false),
        'og_image' => $image ?? null,
    ], is_array($seoOptions ?? null) ? $seoOptions : []));
    $pgNonce = function_exists('csp_nonce') ? rescue(fn () => csp_nonce(), null, false) : null;
    $pgJsonLd = $pgSeo->jsonLdString();
@endphp
<title>{{ $pgSeo->title }}</title>
@if ($pgSeo->description)
<meta name="description" content="{{ $pgSeo->description }}">
@endif
<meta name="robots" content="{{ $pgSeo->robots }}">
<link rel="canonical" href="{{ $pgSeo->canonical }}">
@if ($pgSeo->prevUrl)
<link rel="prev" href="{{ $pgSeo->prevUrl }}">
@endif
@if ($pgSeo->nextUrl)
<link rel="next" href="{{ $pgSeo->nextUrl }}">
@endif
@if ($pgSeo->isIndexable())
@foreach ($pgSeo->alternates as $pgHreflang => $pgHref)
<link rel="alternate" hreflang="{{ $pgHreflang }}" href="{{ $pgHref }}">
@endforeach
@endif
@foreach ($pgSeo->verification as $pgMetaName => $pgMetaContent)
<meta name="{{ $pgMetaName }}" content="{{ $pgMetaContent }}">
@endforeach
<meta property="og:locale" content="{{ $pgSeo->locale }}">
<meta property="og:type" content="{{ $pgSeo->ogType }}">
<meta property="og:site_name" content="{{ $pgSeo->siteName }}">
<meta property="og:title" content="{{ $pgSeo->title }}">
@if ($pgSeo->description)
<meta property="og:description" content="{{ $pgSeo->description }}">
@endif
<meta property="og:url" content="{{ $pgSeo->canonical }}">
@if ($pgSeo->image)
<meta property="og:image" content="{{ $pgSeo->image['url'] }}">
@if ($pgSeo->image['width'] && $pgSeo->image['height'])
<meta property="og:image:width" content="{{ $pgSeo->image['width'] }}">
<meta property="og:image:height" content="{{ $pgSeo->image['height'] }}">
@endif
@if ($pgSeo->image['type'])
<meta property="og:image:type" content="{{ $pgSeo->image['type'] }}">
@endif
@if ($pgSeo->image['alt'])
<meta property="og:image:alt" content="{{ $pgSeo->image['alt'] }}">
@endif
@endif
@if ($pgSeo->publishedTime)
<meta property="article:published_time" content="{{ $pgSeo->publishedTime }}">
@endif
@if ($pgSeo->modifiedTime)
<meta property="article:modified_time" content="{{ $pgSeo->modifiedTime }}">
@endif
<meta name="twitter:card" content="{{ $pgSeo->twitterCard() }}">
<meta name="twitter:title" content="{{ $pgSeo->title }}">
@if ($pgSeo->description)
<meta name="twitter:description" content="{{ $pgSeo->description }}">
@endif
@if ($pgSeo->image)
<meta name="twitter:image" content="{{ $pgSeo->image['url'] }}">
@endif
@if ($pgJsonLd !== '')
<script type="application/ld+json"@if ($pgNonce) nonce="{{ $pgNonce }}"@endif>{!! $pgJsonLd !!}</script>
@endif
