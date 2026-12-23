{{--
    Layout public mobile-first.
      - Blade    : <x-layouts::app-mobile title="Accueil"> ... </x-layouts::app-mobile>
      - Livewire : #[Layout('layouts::app-mobile')] + #[Title('Accueil')]
    Props optionnelles : title, unreadMessages (calculé automatiquement si absent), unreadNotifications,
      immersive (fiche annonce : pas d'en-tête ni de barre d'onglets sur mobile).
    SEO : prop seoData (App\Services\Seo\SeoData), sinon valeurs par défaut (voir <x-seo.meta>).
--}}
@props([
    'title' => null,
    'unreadMessages' => null,
    'unreadNotifications' => 0,
    'immersive' => false,
    // Balises SEO de la page (App\Services\Seo\SeoData) : ->layoutData(['seoData' => …])
    'seoData' => null,
])

@php
    // Badge "Messages" : messages non lus de l'utilisateur connecté (une requête légère)
    $unreadMessages ??= \App\Support\UnreadMessages::count(auth()->user());

    $link = fn (string $name, string $fallback = '#') => \Illuminate\Support\Facades\Route::has($name) ? route($name) : $fallback;

    // Onglets selon le rôle (client / vendeur / admin) — voir App\Support\Navigation
    $tabs = \App\Support\Navigation::tabs(auth()->user(), (int) $unreadMessages);

    $badgeText = fn (int $count) => $count > 99 ? '99+' : (string) $count;
    $path = '/'.ltrim(request()->path(), '/');
    $isActive = fn (array $tab) => (bool) preg_match('#'.$tab['match'].'#', $path);

    // Lien d'onglet : navigation SPA, ou pour un invité sur un onglet protégé, ouverture du modal de connexion
    // (window.EnPixAuth passe à true après une connexion dans le modal : le lien redevient normal).
    $tabLink = fn (array $tab) => ! empty($tab['gate']) && auth()->guest()
        ? new \Illuminate\Support\HtmlString('data-gated x-data x-on:click="if (! window.EnPixAuth) { $event.preventDefault(); $dispatch(\'open-auth-modal\', { action: \''.$tab['gate'].'\' }) }"')
        : new \Illuminate\Support\HtmlString('wire:navigate.hover');
@endphp

<!DOCTYPE html>
<html lang="fr-CI" class="bg-page">
<head>
    @include('partials.app-head', ['title' => $title, 'seoData' => $seoData ?? null])
</head>
<body class="group/body min-h-dvh bg-page font-sans text-navy antialiased" @if ($immersive) data-immersive @endif>
    @include('partials.app-loader')
    <script>window.EnPixAuth = @js(auth()->check())</script>


    {{-- ============================ HEADER ============================ --}}
    {{-- @persist : conservé tel quel d'une page à l'autre (pas de re-rendu, pas de clignotement) --}}
    @persist('app-header')
    <header
        x-data="{ scrolled: false }"
        x-init="scrolled = window.scrollY > 4"
        x-on:scroll.window.passive="scrolled = window.scrollY > 4"
        :data-scrolled="scrolled"
        class="safe-top fixed inset-x-0 top-0 z-50 border-b border-transparent bg-white transition-[background-color,box-shadow,border-color] duration-300 data-[scrolled=true]:border-line data-[scrolled=true]:bg-white/80 data-[scrolled=true]:shadow-sm data-[scrolled=true]:backdrop-blur-lg max-lg:group-data-[immersive]/body:hidden"
    >
        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 lg:px-8">
            <a href="{{ $link('home', url('/')) }}" wire:navigate.hover class="press shrink-0" aria-label="Accueil {{ config('app.name') }}">
                <x-logo />
            </a>

            {{-- Navigation desktop --}}
            <nav class="hidden items-center gap-1 lg:flex" aria-label="Navigation principale">
                @foreach (collect($tabs)->reject(fn ($tab) => ! empty($tab['fab']))->take(4) as $tab)
                    <a href="{{ $tab['href'] }}" {{ $tabLink($tab) }} data-nav-match="{{ $tab['match'] }}" data-active="{{ $isActive($tab) ? 'true' : 'false' }}"
                        @if ($isActive($tab)) aria-current="page" @endif
                        class="press group/link relative inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold text-muted transition-colors hover:bg-slate-100 hover:text-navy data-[active=true]:bg-primary-light data-[active=true]:text-primary">
                        @icon($tab['icon'], 'outline', 'size-5 group-data-[active=true]/link:hidden')
                        @icon($tab['icon'], 'solid', 'size-5 hidden group-data-[active=true]/link:block')
                        {{ $tab['label'] }}
                        @if (array_key_exists('badge', $tab))
                            {{-- Mis à jour en direct par UnreadCounter (événement "unread-count") --}}
                            <span x-data="{ n: {{ (int) $tab['badge'] }} }" x-on:unread-count.window="n = $event.detail.count" x-show="n > 0" x-text="n > 99 ? '99+' : n" @if (! $tab['badge']) style="display: none" @endif
                                class="ml-0.5 inline-flex min-w-5 items-center justify-center rounded-full bg-danger px-1.5 text-[11px] leading-5 font-bold text-white">{{ $badgeText($tab['badge']) }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>

            {{-- Actions --}}
            <div class="flex items-center gap-1">
                <a href="{{ $link('properties.index') }}" wire:navigate.hover
                    class="press flex size-11 items-center justify-center rounded-full text-navy hover:bg-slate-100 lg:hidden"
                    aria-label="Rechercher">
                    @icon('magnifying-glass', 'outline', 'size-6')
                </a>

                @auth
                    @livewire(\App\Livewire\NotificationBell::class, key('bell'))
                @endauth

                {{-- Compte (desktop) --}}
                <div class="hidden lg:block">
                    @auth
                        <div x-data="{ open: false }" class="relative" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                            <button type="button" x-on:click="open = !open" :aria-expanded="open"
                                class="press ml-2 flex items-center gap-2 rounded-full py-1 pr-3 pl-1 hover:bg-slate-100">
                                <x-avatar :user="auth()->user()" class="size-9 text-sm" />
                                <span class="max-w-32 truncate text-sm font-semibold">{{ auth()->user()->name }}</span>
                                @icon('chevron-down', 'micro', 'size-4 text-muted')
                            </button>

                            <div x-show="open" x-cloak
                                x-transition:enter="transition ease-out duration-150"
                                x-transition:enter-start="opacity-0 -translate-y-1"
                                x-transition:enter-end="opacity-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-100"
                                x-transition:leave-end="opacity-0"
                                class="absolute right-0 mt-2 w-56 overflow-hidden rounded-2xl bg-white p-1.5 shadow-lg ring-1 ring-line">
                                <a href="{{ $link('profile', $link('settings.profile')) }}" wire:navigate class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium hover:bg-slate-50">
                                    @icon('user', 'outline', 'size-5 text-muted') Mon profil
                                </a>
                                @if (auth()->user()->isSeller())
                                    <a href="{{ route('seller.dashboard') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium hover:bg-slate-50">
                                        @icon('squares-2x2', 'outline', 'size-5 text-muted') Espace vendeur
                                    </a>
                                @endif
                                @role('admin')
                                    <a href="{{ $link('admin.dashboard') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium hover:bg-slate-50">
                                        @icon('squares-2x2', 'outline', 'size-5 text-muted') Administration
                                    </a>
                                @endrole
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-danger hover:bg-danger-light">
                                        @icon('arrow-right-start-on-rectangle', 'outline', 'size-5') Se déconnecter
                                    </button>
                                </form>
                            </div>
                        </div>
                    @else
                        <div class="ml-2 flex items-center gap-2">
                            <x-button variant="ghost" size="sm" :href="route('login')">Connexion</x-button>
                            <x-button size="sm" :href="route('register')">S'inscrire</x-button>
                        </div>
                    @endauth
                </div>
            </div>
        </div>
    </header>
    @endpersist

    {{-- ============================ CONTENU ============================ --}}
    <main @class([
        'animate-page-in lg:pb-12',
        'pt-header pb-tabbar' => ! $immersive,
        'pb-28 lg:pt-header' => $immersive,
    ])>
        {{-- Barre d'annonce de la promesse (fermable, mémorisée : voir le script de app-head) --}}
        @if (\App\Support\Settings::get('offre.barre_annonce') && ! \App\Services\Seo\SeoService::isPrivatePath($path) && ! $immersive)
            <div class="promo-bar bg-navy text-white" x-data>
                <div class="mx-auto flex max-w-7xl items-center gap-2 px-4 py-2 text-xs sm:text-sm lg:px-8">
                    <a href="{{ route('advantages') }}" wire:navigate class="flex min-w-0 flex-1 items-center gap-2 font-semibold hover:underline">
                        @icon('sparkles', 'mini', 'size-4 shrink-0 text-amber-300')
                        <span class="truncate">Frais d'agence réduits à {{ \App\Support\Offre::pourcentageTexte() }} • Visite dès {{ \App\Support\Offre::fcfa(\App\Support\Offre::visitePremiere(), true) }}</span>
                    </a>
                    <button type="button" class="press -mr-2 flex size-8 shrink-0 items-center justify-center rounded-full text-white/70 hover:bg-white/10 hover:text-white" aria-label="Fermer l'annonce"
                        x-on:click="localStorage.setItem('enpix-promo', '0'); document.documentElement.classList.add('promo-closed')">
                        @icon('x-mark', 'mini', 'size-4')
                    </button>
                </div>
            </div>
        @endif

        {{ $slot }}

        {{-- Pied de page SEO (communes, types, coordonnées) : pages publiques uniquement --}}
        @unless (\App\Services\Seo\SeoService::isPrivatePath($path))
            @include('partials.seo-footer')
        @endunless
    </main>

    {{-- ===================== BARRE D'ONGLETS (mobile) ===================== --}}
    {{-- @persist : conservée entre les pages ; masquée sur les écrans immersifs (fiche, chat) --}}
    @persist('app-tabbar')
    @include('partials.tabbar', ['tabs' => $tabs, 'isActive' => $isActive, 'tabLink' => $tabLink, 'badgeText' => $badgeText])
    @endpersist

    @auth
        @livewire(\App\Livewire\UnreadCounter::class)
    @else
        {{-- Connexion rapide (Discuter, favoris, Mes messages) : formulaires chargés à la 1re ouverture --}}
        @livewire(\App\Livewire\Auth\AuthModal::class)
    @endauth

    <x-toast />
    @include('partials.pwa-prompts', ['install' => true])

    @livewireScripts
    @stack('scripts')
</body>
</html>
