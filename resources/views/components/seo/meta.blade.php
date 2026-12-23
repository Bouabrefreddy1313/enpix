{{--
    Balises SEO du <head> (inclus par partials/app-head) : title, description, robots, canonical,
    Open Graph, Twitter Card, vérifications Google / Bing. Données : App\Services\Seo\SeoData.
--}}
@props(['seo'])

@php
    $siteName = \App\Support\Settings::get('seo.site_name');
    $description = $seo->metaDescription();
@endphp

<title>{{ $seo->fullTitle() }}</title>
@if ($description)
    <meta name="description" content="{{ $description }}">
@endif
<meta name="robots" content="{{ $seo->robots() }}">
@if ($seo->canonical)
    <link rel="canonical" href="{{ $seo->canonical }}">
@endif
@if ($seo->prev)
    <link rel="prev" href="{{ $seo->prev }}">
@endif
@if ($seo->next)
    <link rel="next" href="{{ $seo->next }}">
@endif

@if ($google = \App\Support\Settings::get('seo.google_verification'))
    <meta name="google-site-verification" content="{{ $google }}">
@endif
@if ($bing = \App\Support\Settings::get('seo.bing_verification'))
    <meta name="msvalidate.01" content="{{ $bing }}">
@endif

{{-- Open Graph (aperçus WhatsApp, Facebook) --}}
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:locale" content="fr_CI">
<meta property="og:type" content="{{ $seo->type }}">
<meta property="og:title" content="{{ $seo->fullTitle() }}">
@if ($description)
    <meta property="og:description" content="{{ $description }}">
@endif
<meta property="og:url" content="{{ $seo->canonical ?? url()->current() }}">
@if ($seo->image)
    <meta property="og:image" content="{{ $seo->image }}">
    <meta property="og:image:secure_url" content="{{ $seo->image }}">
    @if ($seo->imageWidth || str_contains($seo->image, '-og.'))
        <meta property="og:image:width" content="{{ $seo->imageWidth ?? 1200 }}">
        <meta property="og:image:height" content="{{ $seo->imageHeight ?? 630 }}">
        <meta property="og:image:type" content="image/jpeg">
    @endif
    <meta property="og:image:alt" content="{{ $seo->imageAlt ?? $seo->fullTitle() }}">
@endif

{{-- Twitter / X --}}
<meta name="twitter:card" content="{{ $seo->image ? 'summary_large_image' : 'summary' }}">
<meta name="twitter:title" content="{{ $seo->fullTitle() }}">
@if ($description)
    <meta name="twitter:description" content="{{ $description }}">
@endif
@if ($seo->image)
    <meta name="twitter:image" content="{{ $seo->image }}">
@endif

<x-seo.schema :schemas="$seo->schemas" />
