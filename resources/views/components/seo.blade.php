@props([
    'title' => config('bookresa.name', 'BookResa'),
    'description' => null,
    'canonical' => url()->current(),
    'robots' => 'index,follow',
    'ogType' => 'website',
    'ogImage' => asset('logo.png'),
    'jsonLd' => null,
    'alternates' => [],
])

@php
    $brandName = config('bookresa.name', 'BookResa');
    $ogLocale = match (app()->getLocale()) {
        'ar' => 'ar_AR',
        default => 'en_US',
    };
    $alternateCollection = collect($alternates);
    $defaultAlternate = $alternateCollection->firstWhere('locale', config('bookresa.default_locale', 'en'))
        ?? $alternateCollection->first();
@endphp

<title>{{ $title }}</title>

@if (filled($description))
    <meta name="description" content="{{ $description }}">
@endif

<meta name="application-name" content="{{ $brandName }}">
<meta name="robots" content="{{ $robots }},max-image-preview:large,max-snippet:-1,max-video-preview:-1">
<link rel="canonical" href="{{ $canonical }}">

<meta property="og:type" content="{{ $ogType }}">
<meta property="og:title" content="{{ $title }}">
@if (filled($description))
    <meta property="og:description" content="{{ $description }}">
@endif
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:site_name" content="{{ $brandName }}">
<meta property="og:locale" content="{{ $ogLocale }}">

@if (filled($ogImage))
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:alt" content="{{ $brandName }} logo">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $title }}">
    @if (filled($description))
        <meta name="twitter:description" content="{{ $description }}">
    @endif
    <meta name="twitter:image" content="{{ $ogImage }}">
    <meta name="twitter:image:alt" content="{{ $brandName }} logo">
@endif

@foreach ($alternates as $alternate)
    <link rel="alternate" hreflang="{{ $alternate['locale'] }}" href="{{ $alternate['url'] }}">
    @if (($alternate['locale'] ?? null) !== app()->getLocale())
        <meta property="og:locale:alternate" content="{{ $alternate['locale'] === 'ar' ? 'ar_AR' : 'en_US' }}">
    @endif
@endforeach

@if (is_array($defaultAlternate) && filled($defaultAlternate['url'] ?? null))
    <link rel="alternate" hreflang="x-default" href="{{ $defaultAlternate['url'] }}">
@endif

@if (filled($jsonLd))
    <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endif
