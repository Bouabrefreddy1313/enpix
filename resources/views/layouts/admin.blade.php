{{--
    Layout du back-office.
      - Blade    : <x-layouts::admin title="Annonces"> ... </x-layouts::admin>
      - Livewire : #[Layout('layouts::admin')] + #[Title('Annonces')]
    Props optionnelles : title, unreadMessages (calculé automatiquement si absent), unreadNotifications.
    Slot optionnel : <x-slot:actions> (boutons à droite du titre de page).
    Prop fullBleed : contenu pleine largeur, sans titre ni marges (boîte de réception).
--}}
@props([
    'title' => null,
    'unreadMessages' => null,
    'unreadNotifications' => 0,
    'fullBleed' => false,
])

@php
    // Badge "Messages" : total des messages clients non lus (une requête légère)
    $unreadMessages ??= \App\Support\UnreadMessages::count(auth()->user());

    $link = fn (string $name, string $fallback = '#') => \Illuminate\Support\Facades\Route::has($name) ? route($name) : $fallback;

    // Annonces à valider (soumises ou modifications en attente) : badge du menu "Validation"
    $pendingModeration = \App\Models\Property::query()->awaitingModeration()->count();

    $menu = [
        ['label' => 'Tableau de bord', 'icon' => 'squares-2x2', 'route' => 'admin.dashboard', 'pattern' => 'admin.dashboard'],
        ['label' => 'Validation', 'icon' => 'clipboard-document-check', 'route' => 'admin.moderation.index', 'pattern' => 'admin.moderation.*', 'count' => $pendingModeration],
        ['label' => 'Annonces', 'icon' => 'home-modern', 'route' => 'admin.properties.index', 'pattern' => 'admin.properties.*'],
        ['label' => 'Messages', 'icon' => 'chat-bubble-left-right', 'route' => 'admin.conversations.index', 'pattern' => 'admin.conversations.*', 'badge' => (int) $unreadMessages],
        ['label' => 'Clients', 'icon' => 'users', 'route' => 'admin.clients.index', 'pattern' => 'admin.clients.*'],
        ['label' => 'Vendeurs', 'icon' => 'building-storefront', 'route' => 'admin.sellers.index', 'pattern' => 'admin.sellers.*'],
        ['label' => 'Statistiques', 'icon' => 'chart-bar', 'route' => 'admin.statistics', 'pattern' => 'admin.statistics*'],
        ['label' => 'Guides', 'icon' => 'book-open', 'route' => 'admin.guides.index', 'pattern' => 'admin.guides.*'],
        ['label' => 'SEO', 'icon' => 'magnifying-glass-circle', 'route' => 'admin.seo.pages', 'pattern' => 'admin.seo.*'],
        ['label' => 'Paramètres', 'icon' => 'cog-6-tooth', 'route' => 'admin.settings', 'pattern' => 'admin.settings*'],
    ];

    $user = auth()->user();
@endphp

<!DOCTYPE html>
<html lang="fr-CI" class="bg-page">
<head>
    @include('partials.app-head', ['title' => $title ? $title.' · Admin' : 'Admin'])
</head>
<body class="min-h-dvh bg-page font-sans text-navy antialiased" x-data="{ sidebarOpen: false }"
    x-on:keydown.escape.window="sidebarOpen = false"
    x-on:livewire:navigating.window="sidebarOpen = false">
    @include('partials.app-loader')


    {{-- Fond du drawer (mobile) --}}
    <div x-show="sidebarOpen" x-cloak
        x-transition:enter="transition-opacity ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
        x-on:click="sidebarOpen = false"
        class="fixed inset-0 z-40 bg-navy/40 backdrop-blur-sm lg:hidden" aria-hidden="true"></div>

    {{-- ============================ SIDEBAR ============================ --}}
    <aside
        :data-open="sidebarOpen"
        class="safe-top fixed inset-y-0 left-0 z-50 flex w-72 -translate-x-full flex-col border-r border-line bg-white transition-transform duration-300 ease-out data-[open=true]:translate-x-0 data-[open=true]:shadow-lg lg:translate-x-0 lg:data-[open=true]:shadow-none"
        aria-label="Menu d'administration"
    >
        <div class="flex h-16 shrink-0 items-center justify-between px-5">
            <a href="{{ $link('admin.dashboard', url('/')) }}" wire:navigate class="press">
                <x-logo />
            </a>
            <button type="button" x-on:click="sidebarOpen = false"
                class="press flex size-10 items-center justify-center rounded-full text-muted hover:bg-slate-100 lg:hidden"
                aria-label="Fermer le menu">
                @icon('x-mark', 'outline', 'size-5')
            </button>
        </div>

        <nav class="no-scrollbar flex-1 overflow-y-auto px-3 py-4">
            <p class="px-3 pb-2 text-[11px] font-semibold tracking-wider text-slate-400 uppercase">Gestion</p>
            <ul class="space-y-1">
                @foreach ($menu as $item)
                    @php $active = request()->routeIs($item['pattern']); @endphp
                    <li>
                        <a href="{{ $link($item['route']) }}" wire:navigate.hover
                            @if ($active) aria-current="page" @endif
                            @class([
                                'press group relative flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition-colors',
                                'bg-primary-light text-primary' => $active,
                                'text-muted hover:bg-slate-50 hover:text-navy' => ! $active,
                            ])>
                            @if ($active)
                                <span class="animate-indicator-in absolute top-2 bottom-2 -left-3 w-1 rounded-r-full bg-primary" aria-hidden="true"></span>
                            @endif
                            @icon($item['icon'], $active ? 'solid' : 'outline', 'size-5 shrink-0')
                            <span class="flex-1">{{ $item['label'] }}</span>
                            @if (! empty($item['count']))
                                <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-warning px-1.5 text-[11px] leading-5 font-bold text-white">{{ $item['count'] > 99 ? '99+' : $item['count'] }}</span>
                            @endif
                            @if (array_key_exists('badge', $item))
                                <span x-data="{ n: {{ (int) $item['badge'] }} }" x-on:unread-count.window="n = $event.detail.count" x-show="n > 0" x-text="n > 99 ? '99+' : n" @if (! $item['badge']) style="display: none" @endif
                                    class="inline-flex min-w-5 items-center justify-center rounded-full bg-danger px-1.5 text-[11px] leading-5 font-bold text-white">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="safe-bottom border-t border-line p-3">
            <a href="{{ $link('home', url('/')) }}" wire:navigate
                class="press flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-muted hover:bg-slate-50 hover:text-navy">
                @icon('arrow-top-right-on-square', 'outline', 'size-5') Voir le site
            </a>
        </div>
    </aside>

    {{-- ============================ ZONE PRINCIPALE ============================ --}}
    <div class="lg:pl-72">
        {{-- Topbar --}}
        <header class="safe-top sticky top-0 z-30 border-b border-line bg-white/85 backdrop-blur-lg">
            <div class="flex h-16 items-center gap-3 px-4 lg:px-8">
                <button type="button" x-on:click="sidebarOpen = true"
                    class="press -ml-1 flex size-10 items-center justify-center rounded-full text-navy hover:bg-slate-100 lg:hidden"
                    aria-label="Ouvrir le menu">
                    @icon('bars-3', 'outline', 'size-6')
                </button>

                <form method="GET" action="{{ $link('admin.properties.index') }}" class="relative max-w-md flex-1" role="search">
                    <label for="admin-search" class="sr-only">Rechercher</label>
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                        @icon('magnifying-glass', 'outline', 'size-5')
                    </span>
                    <input id="admin-search" type="search" name="search" value="{{ request('search') }}"
                        placeholder="Rechercher une annonce, un client…"
                        class="form-input h-10 w-full rounded-xl border-transparent bg-slate-100 pr-4 pl-11 text-base text-navy placeholder:text-slate-400 focus:border-primary focus:bg-white focus:ring-4 focus:ring-primary/15 sm:text-sm">
                </form>

                <div class="ml-auto flex items-center gap-1">
                    @livewire(\App\Livewire\NotificationBell::class, key('bell'))

                    @if ($user)
                        <div x-data="{ open: false }" class="relative" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                            <button type="button" x-on:click="open = !open" :aria-expanded="open"
                                class="press flex items-center gap-2 rounded-full p-1 hover:bg-slate-100 sm:pr-3">
                                <span class="flex size-9 items-center justify-center rounded-full bg-navy text-sm font-bold text-white">
                                    {{ $user->initials() }}
                                </span>
                                <span class="hidden text-left sm:block">
                                    <span class="block max-w-32 truncate text-sm leading-tight font-semibold">{{ $user->name }}</span>
                                    <span class="block text-xs leading-tight text-muted">Administrateur</span>
                                </span>
                            </button>

                            <div x-show="open" x-cloak
                                x-transition:enter="transition ease-out duration-150"
                                x-transition:enter-start="opacity-0 -translate-y-1"
                                x-transition:enter-end="opacity-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-100"
                                x-transition:leave-end="opacity-0"
                                class="absolute right-0 mt-2 w-56 overflow-hidden rounded-2xl bg-white p-1.5 shadow-lg ring-1 ring-line">
                                <div class="px-3 py-2">
                                    <p class="truncate text-sm font-semibold">{{ $user->name }}</p>
                                    <p class="truncate text-xs text-muted">{{ $user->email }}</p>
                                </div>
                                <a href="{{ $link('settings.profile') }}" wire:navigate class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium hover:bg-slate-50">
                                    @icon('user', 'outline', 'size-5 text-muted') Mon profil
                                </a>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-danger hover:bg-danger-light">
                                        @icon('arrow-right-start-on-rectangle', 'outline', 'size-5') Se déconnecter
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </header>

        @if ($fullBleed)
            {{-- Pleine largeur, sans titre (ex. boîte de réception) --}}
            <main class="animate-page-in">
                {{ $slot }}
            </main>
        @else
        <main class="animate-page-in mx-auto max-w-7xl px-4 py-6 lg:px-8 lg:py-8">
            @if ($title || isset($actions))
                <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                    @if ($title)
                        <h1 class="text-2xl font-bold tracking-tight text-navy">{{ $title }}</h1>
                    @endif
                    @isset($actions)
                        <div class="flex items-center gap-2">{{ $actions }}</div>
                    @endisset
                </div>
            @endif

            {{ $slot }}
        </main>
        @endif
    </div>

    @auth
        @livewire(\App\Livewire\UnreadCounter::class)
    @endauth

    <x-toast />
    @include('partials.pwa-prompts', ['install' => false])

    @livewireScripts
    @stack('scripts')
</body>
</html>
