{{--
    /decouvrir — fil vidéo vertical (une annonce par écran). Hauteur = écran moins l'en-tête et la barre d'onglets.
--}}
@php $o = \App\Support\Offre::class; @endphp

<div x-data="discover" class="relative mx-auto max-w-md lg:pt-4">
    <h1 class="sr-only">Découvrir les logements à louer en vidéo</h1>
    {{-- Filtres rapides --}}
    <div class="absolute inset-x-0 top-0 z-20 flex gap-2 p-3 lg:top-4">
        <select wire:model.live="commune" aria-label="Commune"
            class="form-select h-9 min-w-0 flex-1 rounded-full border-0 bg-black/45 py-0 pr-8 pl-3 text-sm font-semibold text-white backdrop-blur-md focus:ring-2 focus:ring-white/60">
            <option value="">Toutes les communes</option>
            @foreach (config('immo.communes') as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
        </select>
        <select wire:model.live="budget" aria-label="Budget maximum"
            class="form-select h-9 rounded-full border-0 bg-black/45 py-0 pr-8 pl-3 text-sm font-semibold text-white backdrop-blur-md focus:ring-2 focus:ring-white/60">
            <option value="">Tout budget</option>
            @foreach ([75000 => '≤ 75 000 F', 150000 => '≤ 150 000 F', 300000 => '≤ 300 000 F', 600000 => '≤ 600 000 F'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
        </select>
        <button type="button" x-on:click="toggleMute()" class="press flex size-9 shrink-0 items-center justify-center rounded-full bg-black/45 text-white backdrop-blur-md"
            :aria-label="muted ? 'Activer le son' : 'Couper le son'">
            <span x-show="muted">@icon('speaker-x-mark', 'mini', 'size-5')</span>
            <span x-show="! muted" x-cloak>@icon('speaker-wave', 'mini', 'size-5')</span>
        </button>
    </div>

    <div x-ref="feed"
        class="no-scrollbar h-[calc(100dvh-9.5rem-env(safe-area-inset-top)-env(safe-area-inset-bottom))] snap-y snap-mandatory overflow-y-auto overscroll-contain bg-black lg:h-[calc(100dvh-7rem)] lg:rounded-3xl"
        aria-label="Annonces en vidéo">
        @forelse ($slides as $i => $slide)
            @php $p = $slide->property; @endphp
            <article class="relative h-full w-full snap-start snap-always overflow-hidden" data-index="{{ $i }}" x-init="observe($el)" wire:key="slide-{{ $p->id }}"
                aria-label="{{ $p->title }}">
                <video data-index="{{ $i }}" src="{{ $slide->video }}" @if ($slide->poster) poster="{{ $slide->poster }}" @endif
                    preload="none" muted loop playsinline webkit-playsinline disablepictureinpicture
                    x-on:click="toggle({{ $i }})"
                    class="absolute inset-0 size-full bg-black object-cover"></video>

                {{-- Lecture en pause (toucher) ou économie de données : bouton lecture --}}
                <button type="button" x-show="current === {{ $i }} && paused" x-cloak x-on:click="toggle({{ $i }})"
                    class="absolute inset-0 z-10 m-auto flex size-20 items-center justify-center rounded-full bg-black/40 text-white backdrop-blur-sm" aria-label="Lire la vidéo">
                    @icon('play', 'solid', 'ml-1 size-10')
                </button>

                <div class="pointer-events-none absolute inset-x-0 bottom-0 h-2/3 bg-gradient-to-t from-black/85 via-black/35 to-transparent"></div>

                {{-- Infos --}}
                <div class="absolute inset-x-0 bottom-0 z-10 p-4 pr-20 text-white">
                    <div class="mb-2 flex flex-wrap gap-1.5">
                        <span class="inline-flex items-center gap-1 rounded-full bg-white/20 px-2.5 py-1 text-[11px] font-bold backdrop-blur-sm">@icon('check-badge', 'micro', 'size-3.5') Vérifié</span>
                        <x-badge-avantage :property="$p" />
                    </div>
                    <p class="text-2xl font-extrabold">{{ $p->formatted_price }}</p>
                    <p class="font-semibold">{{ trim($p->type->label().' '.($p->roomsLabel() ?? '')) }}</p>
                    <p class="flex items-center gap-1 text-sm text-white/85">@icon('map-pin', 'mini', 'size-4') {{ $p->location }}</p>
                    @if ($p->entry_cost)
                        <p class="mt-1 text-xs text-white/80">Pour entrer : {{ $o::fcfa($p->entry_cost, true) }}</p>
                    @endif
                    <a href="{{ $p->url() }}" wire:navigate class="press pointer-events-auto mt-3 inline-flex h-10 items-center gap-1.5 rounded-full bg-white px-4 text-sm font-bold text-navy">
                        Voir le logement @icon('arrow-right', 'mini', 'size-4')
                    </a>
                </div>

                {{-- Actions --}}
                <div class="absolute right-3 bottom-6 z-10 flex flex-col items-center gap-4 text-white">
                    <button type="button"
                        x-data="{ fav: @js(in_array($p->id, $this->favoriteIds)) }"
                        x-on:favorite-toggled.window="$event.detail.id === {{ $p->id }} && (fav = $event.detail.added)"
                        x-on:click="fav = ! fav; $wire.toggleFavorite({{ $p->id }}).then(r => fav = r === true)"
                        :aria-pressed="fav.toString()" aria-label="Favori" class="press flex flex-col items-center gap-1 text-[11px] font-semibold">
                        <span class="flex size-12 items-center justify-center rounded-full bg-black/35 backdrop-blur-sm">
                            <svg viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" :class="fav ? 'fill-danger text-danger' : 'fill-transparent'" class="size-7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" /></svg>
                        </span>
                        Favori
                    </button>
                    <button type="button" wire:click="discuss({{ $p->id }})" class="press flex flex-col items-center gap-1 text-[11px] font-semibold" aria-label="Discuter de ce logement">
                        <span class="flex size-12 items-center justify-center rounded-full bg-black/35 backdrop-blur-sm">@icon('chat-bubble-oval-left', 'outline', 'size-7')</span>
                        Discuter
                    </button>
                    <button type="button" x-on:click="share(@js($slide->share))" class="press flex flex-col items-center gap-1 text-[11px] font-semibold" aria-label="Partager">
                        <span class="flex size-12 items-center justify-center rounded-full bg-black/35 backdrop-blur-sm">@icon('arrow-up-on-square', 'outline', 'size-7')</span>
                        Partager
                    </button>
                </div>
            </article>
        @empty
            <div class="flex h-full flex-col items-center justify-center gap-3 px-6 text-center text-white">
                @icon('film', 'outline', 'size-12 text-white/50')
                <p class="font-semibold">Aucune vidéo pour ces critères.</p>
                <a href="{{ route('properties.index') }}" wire:navigate class="text-sm font-semibold text-sky-300 underline">Voir toutes les annonces</a>
            </div>
        @endforelse

        @if ($hasMore)
            <div class="flex h-24 snap-start items-center justify-center text-white/60" wire:loading.class="animate-pulse" wire:target="loadMore">Chargement…</div>
        @endif
    </div>
</div>
