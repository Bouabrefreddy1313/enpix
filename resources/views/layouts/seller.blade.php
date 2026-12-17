{{--
    Layout de l'espace vendeur (/vendeur).
      - Livewire : #[Layout('layouts::seller')] + #[Title('Mes annonces')]
    Desktop : sidebar (comme l'admin). Mobile : header + barre du bas vendeur avec le bouton central « + » (Publier).
    Slot optionnel : <x-slot:actions> (boutons à droite du titre de page).
--}}
@props([
    'title' => null,
])

@php
    $user = auth()->user();
    $profile = $user->sellerProfile;
    $unreadMessages = \App\Support\UnreadMessages::count($user);

    $tabs = \App\Support\Navigation::tabs($user, $unreadMessages);
    $badgeText = fn (int $count) => $count > 99 ? '99+' : (string) $count;
    $path = '/'.ltrim(request()->path(), '/');
    $isActive = fn (array $tab) => (bool) preg_match('#'.$tab['match'].'#', $path);
    $tabLink = fn (array $tab) => new \Illuminate\Support\HtmlString('wire:navigate.hover');

    $menu = [
        ['label' => 'Tableau de bord', 'icon' => 'squares-2x2', 'route' => 'seller.dashboard', 'pattern' => 'seller.dashboard'],
        ['label' => 'Mes annonces', 'icon' => 'home-modern', 'route' => 'seller.properties.index', 'pattern' => ['seller.properties.index', 'seller.properties.show', 'seller.properties.edit']],
        ['label' => 'Publier un bien', 'icon' => 'plus-circle', 'route' => 'seller.properties.create', 'pattern' => 'seller.properties.create'],
        ['label' => 'Messages', 'icon' => 'chat-bubble-left-right', 'route' => 'conversations.index', 'pattern' => 'conversations.*', 'badge' => $unreadMessages],
        ['label' => 'Mon profil', 'icon' => 'user-circle', 'route' => 'profile', 'pattern' => 'profile'],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="bg-page">
<head>
    @include('partials.app-head', ['title' => $title ? $title.' · Espace vendeur' : 'Espace vendeur'])
</head>
<body class="group/body min-h-dvh bg-page font-sans text-navy antialiased">
    @include('partials.app-loader')

    {{-- ============================ SIDEBAR (desktop) ============================ --}}
    <aside class="fixed inset-y-0 left-0 z-40 hidden w-72 flex-col border-r border-line bg-white lg:flex" aria-label="Menu de l'espace vendeur">
        <div class="flex h-16 shrink-0 items-center px-5">
            <a href="{{ route('seller.dashboard') }}" wire:navigate class="press"><x-logo /></a>
        </div>

        <div class="mx-4 mb-2 rounded-2xl bg-page p-3">
            <p class="truncate text-sm font-bold text-navy">{{ $profile?->displayName() ?? $user->name }}</p>
            <p class="flex items-center gap-1.5 text-xs text-muted">
                {{ $profile?->type?->label() ?? 'Vendeur' }}
                @if ($profile?->is_verified)
                    <span class="inline-flex items-center gap-0.5 font-semibold text-success">@icon('check-badge', 'solid', 'size-4') Vérifié</span>
                @endif
            </p>
        </div>

        <nav class="no-scrollbar flex-1 overflow-y-auto px-3 py-2">
            <ul class="space-y-1">
                @foreach ($menu as $item)
                    @php $active = request()->routeIs(...(array) $item['pattern']); @endphp
                    <li>
                        <a href="{{ route($item['route']) }}" wire:navigate.hover @if ($active) aria-current="page" @endif
                            @class([
                                'press relative flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition-colors',
                                'bg-primary-light text-primary' => $active,
                                'text-muted hover:bg-slate-50 hover:text-navy' => ! $active,
                            ])>
                            @if ($active)
                                <span class="animate-indicator-in absolute top-2 bottom-2 -left-3 w-1 rounded-r-full bg-primary" aria-hidden="true"></span>
                            @endif
                            @icon($item['icon'], $active ? 'solid' : 'outline', 'size-5 shrink-0')
                            <span class="flex-1">{{ $item['label'] }}</span>
                            @if (array_key_exists('badge', $item))
                                <span x-data="{ n: {{ (int) $item['badge'] }} }" x-on:unread-count.window="n = $event.detail.count" x-show="n > 0" x-text="n > 99 ? '99+' : n" @if (! $item['badge']) style="display: none" @endif
                                    class="inline-flex min-w-5 items-center justify-center rounded-full bg-danger px-1.5 text-[11px] leading-5 font-bold text-white">{{ $badgeText((int) $item['badge']) }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="safe-bottom space-y-1 border-t border-line p-3">
            <a href="{{ route('home') }}" wire:navigate class="press flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-muted hover:bg-slate-50 hover:text-navy">
                @icon('arrow-top-right-on-square', 'outline', 'size-5') Voir le site
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="press flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-danger hover:bg-danger-light">
                    @icon('arrow-right-start-on-rectangle', 'outline', 'size-5') Se déconnecter
                </button>
            </form>
        </div>
    </aside>

    {{-- ============================ ZONE PRINCIPALE ============================ --}}
    <div class="lg:pl-72">
        <header class="safe-top sticky top-0 z-30 border-b border-line bg-white/85 backdrop-blur-lg">
            <div class="flex h-16 items-center gap-3 px-4 lg:px-8">
                <a href="{{ route('seller.dashboard') }}" wire:navigate class="press lg:hidden"><x-logo compact /></a>
                <p class="min-w-0 flex-1 truncate text-sm font-semibold text-muted lg:hidden">Espace vendeur</p>

                <div class="ml-auto flex items-center gap-1">
                    <x-button size="sm" :href="route('seller.properties.create')" icon="plus" class="hidden lg:inline-flex">Publier un bien</x-button>
                    @livewire(\App\Livewire\NotificationBell::class, key('bell'))
                </div>
            </div>
        </header>

        <main class="animate-page-in mx-auto max-w-6xl px-4 pt-5 pb-tabbar lg:px-8 lg:py-8">
            @if ($title || isset($actions))
                <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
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
    </div>

    {{-- ===================== BARRE D'ONGLETS (mobile) ===================== --}}
    @persist('app-tabbar')
    @include('partials.tabbar', ['tabs' => $tabs, 'isActive' => $isActive, 'tabLink' => $tabLink, 'badgeText' => $badgeText])
    @endpersist

    @livewire(\App\Livewire\UnreadCounter::class)

    <x-toast />
    @include('partials.pwa-prompts', ['install' => true])

    @livewireScripts
    @stack('scripts')
</body>
</html>
