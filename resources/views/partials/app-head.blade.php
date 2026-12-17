{{-- <head> commun aux layouts EnPix (public + admin) --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#FFFFFF">
<meta name="format-detection" content="telephone=no">

{{-- PWA : manifest, icônes, iOS (écran d'accueil + écrans de démarrage) --}}
@include('partials.pwa-head')

{{-- Messagerie : mode (reverb|polling) et identité, lus par resources/js/echo.js et notifications.js --}}
<meta name="chat-driver" content="{{ config('chat.driver') }}">
@auth
    <meta name="user-id" content="{{ auth()->id() }}">
    <meta name="user-role" content="{{ auth()->user()->primaryRole() }}">
    <meta name="chat-url" content="{{ auth()->user()->isAdmin() ? url('/admin/messages').'?c={id}' : url('/messages').'/{id}' }}">
@endauth

<title>{{ $title ? $title.' · '.config('app.name') : config('app.name') }}</title>

{{-- SEO : balises spécifiques à la page (slot "seo") ou valeurs par défaut --}}
@if (isset($seo) && trim((string) $seo) !== '')
    {{ $seo }}
@else
    <meta name="description" content="Annonces immobilières à Abidjan : appartements, maisons, villas et terrains à louer ou à vendre, avec photos et vidéos.">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $title ? $title.' · '.config('app.name') : config('app.name') }}">
    <meta property="og:url" content="{{ url()->current() }}">
@endif

{{-- Active les animations x-reveal uniquement si JS est disponible --}}
<script>document.documentElement.classList.add('js')</script>

@include('partials.fonts')

{{-- JS public léger ; temps réel (Echo, chat) seulement si connecté ; code admin seulement pour l'admin --}}
@vite(['resources/css/app.css', 'resources/js/app.js'])
@auth
    @vite(['resources/js/realtime.js'])
    @if (auth()->user()->isAdmin())
        @vite(['resources/js/admin.js'])
    @elseif (auth()->user()->isSeller())
        {{-- Vendeur : envoi des photos et vidéos de ses annonces --}}
        @vite(['resources/js/uploader.js'])
    @endif
@endauth
@livewireStyles
