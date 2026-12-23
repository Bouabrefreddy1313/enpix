{{--
    Carte d'annonce.
      <x-property-card :property="$property" :favorited="in_array($property->id, $this->favoriteIds)" />

    Pour éviter le N+1, chargez les annonces avec le scope ->forCards().
    Props :
      - favorited : état initial du cœur
      - gallery   : mini-carrousel swipable (false dans un carrousel Swiper pour éviter les conflits de gestes)
      - eager     : charge la 1re image immédiatement (cartes visibles au chargement)
--}}
@props([
    'property',
    'favorited' => false,
    'gallery' => true,
    'eager' => false,
])

@php
    $media = $property->relationLoaded('media')
        ? $property->media->whereIn('collection_name', ['cover', 'images'])->take(5)
        : $property->media()->whereIn('collection_name', ['cover', 'images'])->orderBy('order_column')->limit(5)->get();

    $kind = trim($property->type->label().' '.($property->roomsLabel() ?? ''));
    // Texte alternatif : photo personnalisée, sinon « Appartement 3 pièces à louer à Cocody, Angré »
    $alt = fn ($m, $i) => $m->getCustomProperty('alt') ?: $kind.' à louer à '.$property->location.($i ? ' – photo '.($i + 1) : '');

    $slides = $media->take($gallery ? 5 : 1)->values()->map(fn ($m, $i) => [
        'alt' => $alt($m, $i),
        'src' => \App\Support\MediaUrl::available($m, ['card']),
        'srcset' => \App\Support\ResponsiveImage::srcset($m),
        'tiny' => $m->hasGeneratedConversion('tiny') ? \App\Support\MediaUrl::conversion($m, 'tiny') : null,
    ])->values();

    $url = $property->url();
    $isNew = $property->published_at?->gt(now()->subDays(7));
    $hasVideo = (bool) ($property->has_video ?? false);
    $hasRooms = $property->type->hasRooms();
    $rented = $property->status === \App\Enums\PropertyStatus::Loue;
    // Logement géré par EnPix avec avantages (jamais sur une annonce vendeur : options réservées à l'admin)
    $enpix = $property->hasEnpixOffer() && ! $rented;
    $savings = $enpix && $property->offre_frais_reduits ? (int) $property->offre_economie : 0;
@endphp

<article
    x-data="{
        i: 0,
        n: {{ $slides->count() }},
        fav: @js((bool) $favorited),
        pop: false,
        go(dir) {
            const t = this.$refs.track;
            t.scrollTo({ left: t.clientWidth * Math.max(0, Math.min(this.n - 1, this.i + dir)), behavior: 'smooth' });
        },
        toggle() {
            this.fav = ! this.fav;
            this.pop = false;
            this.$nextTick(() => this.pop = this.fav);
            this.$wire.toggleFavorite({{ $property->id }}).then((added) => {
                this.fav = added === true;
            });
        },
    }"
    x-on:favorite-toggled.window="$event.detail.id === {{ $property->id }} && (fav = $event.detail.added)"
    {{ $attributes->merge(['class' => 'group relative flex flex-col overflow-hidden rounded-2xl bg-card transition duration-300 hover:-translate-y-1 hover:shadow-lg '
        .($enpix ? 'shadow-md shadow-primary/15 ring-2 ring-primary/40 hover:shadow-primary/25' : 'shadow-sm ring-1 ring-line/60 hover:shadow-navy/10')]) }}
>
    {{-- ============================ Visuel ============================ --}}
    <div class="relative aspect-[4/3] overflow-hidden bg-primary-light">
        <div x-ref="track"
            x-on:scroll.debounce.60ms="i = Math.round($refs.track.scrollLeft / $refs.track.clientWidth)"
            class="no-scrollbar flex h-full snap-x snap-mandatory overflow-x-auto overscroll-x-contain">
            @forelse ($slides as $slide)
                <a href="{{ $url }}" wire:navigate @if (! $loop->first) tabindex="-1" aria-hidden="true" @endif
                    class="relative block h-full w-full shrink-0 snap-center snap-always overflow-hidden"
                    @if ($loop->first) aria-label="{{ $property->title }}" @endif>
                    {{-- Placeholder flou --}}
                    @if ($slide['tiny'])
                        <span class="absolute inset-0 scale-110 bg-cover bg-center blur-xl" style="background-image: url('{{ $slide['tiny'] }}')" aria-hidden="true"></span>
                    @else
                        <span class="skeleton absolute inset-0 rounded-none!" aria-hidden="true"></span>
                    @endif

                    <img src="{{ $slide['src'] }}" alt="{{ $slide['alt'] }}"
                        @if ($slide['srcset']) srcset="{{ $slide['srcset'] }}" sizes="{{ \App\Support\ResponsiveImage::CARD_SIZES }}" @endif
                        loading="{{ $eager && $loop->first ? 'eager' : 'lazy' }}"
                        @if ($eager && $loop->first) fetchpriority="high" @endif
                        decoding="async" width="800" height="600"
                        x-data="{ loaded: false }" x-init="loaded = $el.complete && $el.naturalWidth > 0"
                        x-on:load="loaded = true"
                        :class="loaded ? 'opacity-100' : 'opacity-0'"
                        class="relative size-full object-cover opacity-0 transition duration-500 ease-out group-hover:scale-105">
                </a>
            @empty
                <a href="{{ $url }}" wire:navigate class="flex h-full w-full items-center justify-center text-primary/40" aria-label="{{ $property->title }}">
                    @icon($property->type->icon(), 'outline', 'size-12')
                </a>
            @endforelse
        </div>

        {{-- Badges --}}
        <div class="pointer-events-none absolute top-2.5 left-2.5 flex flex-wrap gap-1.5">
            @if ($enpix)
                {{-- Logement EnPix : les avantages remplacent les autres badges (2 maximum) --}}
                <x-badge-avantage :property="$property" />
            @elseif ($rented)
                <span class="rounded-full bg-navy px-2.5 py-1 text-[11px] leading-none font-bold text-white shadow-sm">Loué</span>
            @elseif ($property->isAvailableNow())
                <span class="rounded-full bg-primary px-2.5 py-1 text-[11px] leading-none font-bold text-white shadow-sm">Disponible</span>
            @else
                <span class="rounded-full bg-white/95 px-2.5 py-1 text-[11px] leading-none font-bold text-navy shadow-sm">{{ $property->availabilityLabel() }}</span>
            @endif

            @if ($hasVideo && ! $enpix)
                <span class="inline-flex items-center gap-1 rounded-full bg-white/95 px-2 py-1 text-[11px] leading-none font-bold text-navy shadow-sm">
                    <svg class="size-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.3 2.84A1.5 1.5 0 0 0 4 4.11v11.78a1.5 1.5 0 0 0 2.3 1.27l9.34-5.89a1.5 1.5 0 0 0 0-2.54L6.3 2.84Z"/></svg>
                    Vidéo
                </span>
            @endif

            @if ($isNew && ! $enpix)
                <span class="rounded-full bg-success px-2.5 py-1 text-[11px] leading-none font-bold text-white shadow-sm">Nouveau</span>
            @endif
        </div>

        {{-- Favori --}}
        <button type="button" x-on:click.prevent.stop="toggle()"
            :aria-pressed="fav.toString()"
            :aria-label="fav ? 'Retirer des favoris' : 'Ajouter aux favoris'"
            class="press absolute top-2 right-2 z-10 flex size-10 items-center justify-center rounded-full bg-white/90 shadow-sm backdrop-blur-sm hover:bg-white">
            <svg viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"
                :class="[fav ? 'fill-danger text-danger' : 'fill-transparent text-navy', pop ? 'animate-heart-pop' : '']"
                class="size-5 transition-colors {{ $favorited ? 'fill-danger text-danger' : 'fill-transparent text-navy' }}">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" />
            </svg>
        </button>

        {{-- Navigation (desktop) + points --}}
        @if ($slides->count() > 1)
            <button type="button" x-on:click.prevent="go(-1)" x-show="i > 0" x-cloak tabindex="-1" aria-hidden="true"
                class="absolute top-1/2 left-2 hidden size-8 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-navy opacity-0 shadow transition group-hover:opacity-100 lg:flex">
                @icon('chevron-left', 'mini', 'size-5')
            </button>
            <button type="button" x-on:click.prevent="go(1)" x-show="i < n - 1" tabindex="-1" aria-hidden="true"
                class="absolute top-1/2 right-2 hidden size-8 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-navy opacity-0 shadow transition group-hover:opacity-100 lg:flex">
                @icon('chevron-right', 'mini', 'size-5')
            </button>

            <div class="pointer-events-none absolute inset-x-0 bottom-2.5 flex justify-center gap-1" aria-hidden="true">
                @foreach ($slides as $slide)
                    <span class="h-1.5 rounded-full shadow-sm transition-all duration-300"
                        :class="i === {{ $loop->index }} ? 'w-4 bg-white' : 'w-1.5 bg-white/60'"></span>
                @endforeach
            </div>
        @endif
    </div>

    {{-- ============================ Infos ============================ --}}
    <div class="relative flex flex-1 flex-col p-4">
        <p class="text-lg leading-tight font-bold text-primary">{{ $property->formatted_price }}</p>
        @if ($property->entry_cost)
            <p class="mt-0.5 text-xs font-medium text-muted">
                {{ $savings ? 'Entrée' : 'Pour entrer' }} : <span class="font-semibold text-navy">{{ \App\Support\Offre::fcfa($property->entry_cost, $savings > 0) }}</span>
                @if ($savings)
                    · <span class="font-semibold text-[#16A34A]">vous économisez {{ \App\Support\Offre::fcfa($savings, true) }}</span>
                @endif
            </p>
        @endif

        <p class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs font-semibold tracking-wide text-primary/80 uppercase">
            {{ $kind }}
            @if ($enpix)
                <span class="inline-flex items-center gap-1 rounded-full bg-primary-light px-2 py-0.5 text-[10px] tracking-normal text-primary normal-case">
                    <img src="/icons/icon-192.png" alt="" width="12" height="12" loading="lazy" class="size-3 rounded-sm">Géré par EnPix
                </span>
            @endif
        </p>
        <h3 class="mt-0.5 line-clamp-2 leading-snug font-semibold text-navy">
            {{-- Lien étiré : toute la zone texte est cliquable --}}
            <a href="{{ $url }}" wire:navigate class="after:absolute after:inset-0 focus:outline-none focus-visible:after:rounded-b-2xl focus-visible:after:ring-2 focus-visible:after:ring-primary">
                {{ $property->title }}
            </a>
        </h3>

        <p class="mt-1.5 flex items-center gap-1 text-sm text-muted">
            @icon('map-pin', 'mini', 'size-4 shrink-0 text-primary/70')
            <span class="truncate">{{ $property->location }}</span>
        </p>

        <div class="mt-auto pt-3">
        <div class="flex items-center gap-4 border-t border-line pt-3 text-sm font-medium text-muted">
            @if ($hasRooms && $property->bedrooms > 0)
                <span class="inline-flex items-center gap-1.5" title="{{ $property->bedrooms }} chambre(s)">
                    <x-icons.bed class="size-4.5" />
                    {{ $property->bedrooms }}<span class="sr-only"> chambre(s)</span>
                </span>
            @endif
            @if ($hasRooms && $property->bathrooms > 0)
                <span class="inline-flex items-center gap-1.5" title="{{ $property->bathrooms }} douche(s)">
                    <x-icons.bath class="size-4.5" />
                    {{ $property->bathrooms }}<span class="sr-only"> douche(s)</span>
                </span>
            @endif
            @if (in_array($property->electricity_meter?->value, ['individuel', 'prepaye'], true))
                <span class="inline-flex items-center gap-1" title="Compteur d'électricité {{ $property->electricity_meter->label() }}">
                    @icon('bolt', 'mini', 'size-4 text-amber-500')<span class="text-xs">{{ $property->electricity_meter->shortLabel() }}</span>
                </span>
            @endif
            @if ($property->surface_m2)
                <span class="inline-flex items-center gap-1.5" title="Surface">
                    <x-icons.area class="size-4.5" />
                    {{ number_format($property->surface_m2, 0, ',', ' ') }} m²
                </span>
            @endif
            @if ($property->furnished)
                <span class="ml-auto rounded-full bg-primary-light px-2 py-0.5 text-[11px] font-semibold text-primary">Meublé</span>
            @endif
        </div>
        </div>
    </div>
</article>
