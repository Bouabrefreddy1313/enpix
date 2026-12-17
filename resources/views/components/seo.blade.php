{{--
    Balises SEO / Open Graph / Twitter + JSON-LD. À placer dans le slot "seo" du layout :
      <x-slot:seo>
          <x-seo :title="..." :description="..." :image="..." :url="..." type="product" :json-ld="$data" />
      </x-slot:seo>
--}}
@props([
    'title',
    'description' => null,
    'image' => null,
    'url' => null,
    'type' => 'website',
    'jsonLd' => null,
])

@php
    $url ??= url()->current();
    $fullTitle = $title.' · '.config('app.name');
@endphp

@if ($description)
    <meta name="description" content="{{ $description }}">
@endif
<link rel="canonical" href="{{ $url }}">

<meta property="og:site_name" content="{{ config('app.name') }}">
<meta property="og:locale" content="fr_CI">
<meta property="og:type" content="{{ $type }}">
<meta property="og:title" content="{{ $fullTitle }}">
@if ($description)
    <meta property="og:description" content="{{ $description }}">
@endif
<meta property="og:url" content="{{ $url }}">
@if ($image)
    <meta property="og:image" content="{{ $image }}">
    <meta property="og:image:secure_url" content="{{ $image }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $title }}">
@endif

<meta name="twitter:card" content="{{ $image ? 'summary_large_image' : 'summary' }}">
<meta name="twitter:title" content="{{ $fullTitle }}">
@if ($description)
    <meta name="twitter:description" content="{{ $description }}">
@endif
@if ($image)
    <meta name="twitter:image" content="{{ $image }}">
@endif

@if ($jsonLd)
    {{-- JSON_HEX_TAG : empêche toute fermeture prématurée de la balise <script> --}}
    <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endif
