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

{{-- SEO : balises de la page (SeoData passé par le layout), sinon valeurs par défaut
     (noindex automatique sur les zones privées et la recherche interne). Voir App\Services\Seo. --}}
{{-- Barre d'annonce fermée : masquée avant l'affichage (aucun clignotement) --}}
<script>try { if (localStorage.getItem('enpix-promo') === '0') document.documentElement.classList.add('promo-closed') } catch (e) {}</script>
<x-seo.meta :seo="$seoData ?? app(\App\Services\Seo\SeoService::class)->defaults($title ?? null)" />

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
