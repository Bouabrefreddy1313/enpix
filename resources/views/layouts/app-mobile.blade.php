{{--
    Layout public mobile-first.
      - Blade    : <x-layouts::app-mobile title="Accueil"> ... </x-layouts::app-mobile>
      - Livewire : #[Layout('layouts::app-mobile')] + #[Title('Accueil')]
    Props optionnelles : title, unreadMessages (calculé automatiquement si absent), unreadNotifications,
      immersive (fiche annonce : pas d'en-tête ni de barre d'onglets sur mobile).
    Slot optionnel : <x-slot:seo> (balises meta / Open Graph, voir <x-seo>).
--}}
@props([
    'title' => null,
    'unreadMessages' => null,
    'unreadNotifications' => 0,
    'immersive' => false,
])

@php
    // Badge "Messages" : messages non lus de l'utilisateur connecté (une requête légère)
    $unreadMessages ??= \App\Support\UnreadMessages::count(auth()->user());

    $link = fn (string $name, string $fallback = '#') => \Illuminate\Support\Facades\Route::has($name) ? route($name) : $fallback;

    $tabs = [
        // match : expression régulière sur le chemin (onglet actif recalculé en JS, voir ui.js)
        ['label' => 'Accueil', 'icon' => 'home', 'href' => $link('home', url('/')), 'match' => '^/$'],
        ['label' => 'Rechercher', 'icon' => 'magnifying-glass', 'href' => $link('properties.index'), 'match' => '^/annonces'],
        ['label' => 'Favoris', 'icon' => 'heart', 'href' => $link('favorites.index'), 'match' => '^/favoris'],
        // gate : pour un invité, ouvre le modal de connexion rapide au lieu de la page
        ['label' => 'Messages', 'icon' => 'chat-bubble-left-right', 'href' => $link('conversations.index'), 'match' => '^/messages', 'badge' => (int) $unreadMessages, 'gate' => 'messages'],
        [
            'label' => 'Profil',
            'icon' => 'user',
            'href' => auth()->check() ? $link('profile', $link('settings.profile')) : $link('login'),
            'match' => '^/(profil|settings|login|register)',
        ],
    ];

    $badgeText = fn (int $count) => $count > 99 ? '99+' : (string) $count;
    $path = '/'.ltrim(request()->path(), '/');
    $isActive = fn (array $tab) => (bool) preg_match('#'.$tab['match'].'#', $path);

    // Lien d'onglet : navigation SPA, ou pour un invité sur un onglet protégé, ouverture du modal de connexion
    // (window.EnPixAuth passe à true après une connexion dans le modal : le lien redevient normal).
    $tabLink = fn (array $tab) => ! empty($tab['gate']) && auth()->guest()
        ? new \Illuminate\Support\HtmlString('x-data x-on:click="if (! window.EnPixAuth) { $event.preventDefault(); $dispatch(\'open-auth-modal\', { action: \''.$tab['gate'].'\' }) }"')
        : new \Illuminate\Support\HtmlString('wire:navigate.hover');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="bg-page">
<head>
    @include('partials.app-head', ['title' => $title, 'seo' => $seo ?? null])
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
                @foreach (array_slice($tabs, 0, 4) as $tab)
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

                <a href="{{ $link('notifications.index') }}" wire:navigate
                    class="press relative flex size-11 items-center justify-center rounded-full text-navy hover:bg-slate-100"
                    aria-label="Notifications">
                    @icon('bell', 'outline', 'size-6')
                    @if ($unreadNotifications > 0)
                        <span class="absolute top-2.5 right-2.5 size-2.5 rounded-full bg-danger ring-2 ring-white" aria-hidden="true"></span>
                        <span class="sr-only">{{ $unreadNotifications }} notification(s) non lue(s)</span>
                    @endif
                </a>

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
        {{ $slot }}
    </main>

    {{-- ===================== BARRE D'ONGLETS (mobile) ===================== --}}
    {{-- @persist : conservée entre les pages ; masquée sur les écrans immersifs (fiche, chat) --}}
    @persist('app-tabbar')
    <nav class="safe-bottom fixed inset-x-0 bottom-0 z-50 border-t border-line bg-white/90 backdrop-blur-lg group-data-[immersive]/body:hidden lg:hidden"
        aria-label="Navigation">
        <ul class="mx-auto grid h-16 max-w-md grid-cols-5">
            @foreach ($tabs as $tab)
                <li class="relative">
                    <a href="{{ $tab['href'] }}" {{ $tabLink($tab) }} data-nav-match="{{ $tab['match'] }}" data-active="{{ $isActive($tab) ? 'true' : 'false' }}"
                        @if ($isActive($tab)) aria-current="page" @endif
                        class="press group/link flex h-full flex-col items-center justify-center gap-1 text-[11px] font-semibold text-slate-400 transition-colors hover:text-navy data-[active=true]:text-primary">
                        <span class="animate-indicator-in absolute top-0 left-1/2 -ml-4 hidden h-1 w-8 rounded-b-full bg-primary group-data-[active=true]/link:block" aria-hidden="true"></span>

                        <span class="relative">
                            @icon($tab['icon'], 'outline', 'size-6 group-data-[active=true]/link:hidden')
                            @icon($tab['icon'], 'solid', 'size-6 hidden group-data-[active=true]/link:block')
                            @if (array_key_exists('badge', $tab))
                                <span x-data="{ n: {{ (int) $tab['badge'] }} }" x-on:unread-count.window="n = $event.detail.count" x-show="n > 0" x-text="n > 99 ? '99+' : n" @if (! $tab['badge']) style="display: none" @endif
                                    class="absolute -top-1.5 -right-2.5 inline-flex min-w-[18px] items-center justify-center rounded-full bg-danger px-1 text-[10px] leading-[18px] font-bold text-white ring-2 ring-white">{{ $badgeText($tab['badge']) }}</span>
                            @endif
                        </span>
                        <span>{{ $tab['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>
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
