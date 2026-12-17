{{--
    Barre d'onglets mobile animée (client, vendeur ou admin selon App\Support\Navigation).
    Variables : $tabs, $isActive (closure), $tabLink (closure : attributs du lien), $badgeText (closure).

    Un seul indicateur (cercle bleu bordé de la couleur de fond + encoche) glisse vers l'onglet actif
    avec un easing élastique ; l'icône active monte dans le cercle (blanche), le libellé reste dessous.
    Logique : resources/js/tabbar.js — styles : « Barre d'onglets animée » dans resources/css/theme.css.
    Masquée sur les écrans immersifs (fiche, chat) et sur desktop.
--}}
@php
    $count = count($tabs);
    $activeIndex = collect($tabs)->search(fn ($tab) => $isActive($tab));
@endphp

<nav x-data="tabbar" x-on:livewire:navigated.window="sync()"
    style="--tab-count: {{ $count }}"
    class="tabbar safe-bottom fixed inset-x-0 bottom-0 z-50 group-data-[immersive]/body:hidden lg:hidden"
    aria-label="Onglets de navigation">
    <div class="relative mx-auto max-w-md">
        {{-- ===== Indicateur partagé : encoche + cercle, déplacé par transform uniquement ===== --}}
        <div class="tabbar-indicator pointer-events-none absolute top-0 left-0 h-16"
            :style="indicatorStyle()" :class="active < 0 && 'opacity-0'"
            @if ($activeIndex === false) style="opacity: 0" @else style="transform: translate3d({{ $activeIndex * 100 }}%, 0, 0)" @endif
            aria-hidden="true">
            <span class="tabbar-notch"></span>
            <span class="tabbar-circle"></span>
        </div>

        <ul class="relative grid h-16" style="grid-template-columns: repeat({{ $count }}, minmax(0, 1fr))" role="tablist">
            @foreach ($tabs as $i => $tab)
                @php $current = $isActive($tab); @endphp
                <li role="presentation" class="relative" data-tab-match="{{ $tab['match'] }}"
                    x-on:click="select({{ $i }}, $event)"
                    :data-active="(active === {{ $i }}).toString()" data-active="{{ $current ? 'true' : 'false' }}">
                    <a href="{{ $tab['href'] }}" {{ $tabLink($tab) }} role="tab"
                        :aria-selected="(active === {{ $i }}).toString()" aria-selected="{{ $current ? 'true' : 'false' }}"
                        @if ($current) aria-current="page" @endif
                        @if (! empty($tab['fab'])) data-fab @endif
                        class="tabbar-tab flex h-full flex-col items-center justify-end gap-0.5 pb-2 outline-none"
                        aria-label="{{ $tab['label'] }}{{ ! empty($tab['badge']) ? ', '.$tab['badge'].' non lu'.($tab['badge'] > 1 ? 's' : '') : '' }}">

                        {{-- Icône : monte dans le cercle quand l'onglet est actif (le badge la suit) --}}
                        <span class="tabbar-icon relative">
                            <span class="tabbar-icon-inner flex size-7 items-center justify-center">
                                @icon($tab['icon'], 'outline', 'size-6')
                            </span>

                            @if (array_key_exists('badge', $tab))
                                {{-- Mis à jour en direct (événement "unread-count") ; petite pulsation à chaque changement --}}
                                <span x-data="{ n: {{ (int) $tab['badge'] }} }"
                                    x-on:unread-count.window="n = $event.detail.count"
                                    x-init="$watch('n', () => { $el.classList.remove('tabbar-badge-pulse'); void $el.offsetWidth; $el.classList.add('tabbar-badge-pulse') })"
                                    x-show="n > 0" x-text="n > 99 ? '99+' : n" @if (! $tab['badge']) style="display: none" @endif
                                    class="absolute -top-1.5 -right-2.5 inline-flex min-w-[18px] items-center justify-center rounded-full bg-danger px-1 text-[10px] leading-[18px] font-bold text-white ring-2 ring-white"
                                    aria-hidden="true">{{ $badgeText((int) $tab['badge']) }}</span>
                            @endif
                        </span>

                        <span class="tabbar-label max-w-full truncate px-0.5 text-[11px]">{{ $tab['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</nav>
