@use('App\Enums\PropertyFeature')
@use('App\Enums\PropertyStatus')
@use('App\Enums\SecurityFeature')
@use('App\Models\Property')
@use('App\Support\PhoneNumber')

@php
    $p = $property;
    $items = $this->gallery;
    $count = count($items);
    $imageCount = collect($items)->where('type', 'image')->count();
    $videos = collect($items)->where('type', 'video')->values();
    $url = $p->url();
    $rented = $this->isRented();

    $user = auth()->user();
    $isAdmin = (bool) $user?->isAdmin();
    // Le vendeur qui regarde SA propre annonce : bandeau « C'est votre annonce » au lieu du contact
    $isOwner = ! $isAdmin && $p->isOwnedBy($user);
    $available = $p->status === PropertyStatus::Publie;
    $isFav = in_array($p->id, $this->favoriteIds);

    $phone = config('immo.phone');
    $whatsapp = 'https://wa.me/'.config('immo.whatsapp').'?text='.rawurlencode("Bonjour, je suis intéressé(e) par l'annonce {$p->reference} : {$url}");
    $shareTitle = $p->title.' – '.html_entity_decode($p->formatted_price);
    // Partage WhatsApp : lien court + texte prêt à envoyer + image 1080 × 1080
    $shortUrl = route('short', \Illuminate\Support\Str::lower((string) $p->reference));
    $shareText = 'Regarde ce logement à '.$p->commune.' : '.trim(html_entity_decode(strip_tags($p->formatted_price)), ' ')
        .' – '.trim($p->type->label().' '.($p->roomsLabel() ?? '')).($p->quartier ? ', '.$p->quartier : '').'.';
    $shareImage = ($p->getFirstMedia('cover') || $p->getFirstMedia('images')) ? \App\Services\ShareImageService::url($p) : null;
    $priceLabel = $p->isShortStay() ? 'Prix par nuit' : 'Loyer mensuel';

    $features = collect($p->features ?? [])->map(fn ($f) => PropertyFeature::tryFrom($f))->filter();
    $hasRooms = $p->type->hasRooms();

    $yesNo = fn ($v) => $v === null ? null : ($v ? 'Oui' : 'Non');
    $security = collect($p->security ?? [])->map(fn ($v) => SecurityFeature::tryFrom($v)?->label())->filter()->implode(', ');

    $specs = array_values(array_filter([
        ['icon' => 'flux:'.$p->type->icon(), 'label' => 'Type', 'value' => $p->type->label()],
        $p->roomsLabel() ? ['icon' => 'flux:squares-2x2', 'label' => 'Pièces', 'value' => $p->rooms] : null,
        $hasRooms && $p->bedrooms ? ['icon' => 'bed', 'label' => 'Chambres', 'value' => $p->bedrooms] : null,
        $hasRooms && $p->bathrooms ? ['icon' => 'bath', 'label' => 'Douches', 'value' => $p->bathrooms] : null,
        $p->internal_toilets !== null ? ['icon' => 'flux:check-badge', 'label' => 'Toilettes internes', 'value' => $yesNo($p->internal_toilets)] : null,
        $p->kitchen ? ['icon' => 'flux:fire', 'label' => 'Cuisine', 'value' => $p->kitchen->label()] : null,
        $p->surface_m2 ? ['icon' => 'area', 'label' => 'Surface', 'value' => number_format($p->surface_m2, 0, ',', ' ').' m²'] : null,
        $hasRooms ? ['icon' => 'flux:sparkles', 'label' => 'Meublé', 'value' => $p->furnished ? 'Oui' : 'Non'] : null,
        $p->floor !== null ? ['icon' => 'flux:building-office', 'label' => 'Étage', 'value' => $p->floor === 0 ? 'Rez-de-chaussée' : $p->floor.($p->floor === 1 ? 'er' : 'e')] : null,
        $p->electricity_meter ? ['icon' => 'flux:bolt', 'label' => 'Compteur électricité', 'value' => $p->electricity_meter->label()] : null,
        $p->water_meter ? ['icon' => 'flux:beaker', 'label' => 'Compteur d\'eau', 'value' => $p->water_meter->label()] : null,
        ['icon' => 'flux:truck', 'label' => 'Parking', 'value' => $p->parking ? 'Oui' : 'Non'],
        $p->car_access !== null ? ['icon' => 'flux:map', 'label' => 'Accès voiture', 'value' => $yesNo($p->car_access)] : null,
        $security !== '' ? ['icon' => 'flux:shield-check', 'label' => 'Sécurité', 'value' => $security] : null,
        $p->lease_duration ? ['icon' => 'flux:calendar-days', 'label' => 'Durée', 'value' => $p->lease_duration->label()] : null,
    ]));

    $hasCoords = $p->latitude && $p->longitude;
    if ($hasCoords) {
        $lat = (float) $p->latitude;
        $lng = (float) $p->longitude;
        $d = 0.006;
        $mapSrc = 'https://www.openstreetmap.org/export/embed.html?bbox='.($lng - $d).'%2C'.($lat - $d).'%2C'.($lng + $d).'%2C'.($lat + $d).'&layer=mapnik&marker='.$lat.'%2C'.$lng;
        $mapLink = 'https://www.google.com/maps/search/?api=1&query='.$lat.','.$lng;
    } else {
        $mapLink = 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($p->quartier.', '.$p->commune.', '.$p->city.', Côte d\'Ivoire');
    }

    $floating = 'press flex size-10 items-center justify-center rounded-full bg-white/90 text-navy shadow-md backdrop-blur-sm hover:bg-white';
@endphp

<div x-data="gallery(@js($items))" x-init="$store.recent.push({{ $p->id }})">
    {{-- ============================ GALERIE ============================ --}}
    <section class="lg:mx-auto lg:max-w-7xl lg:px-8 lg:pt-6" aria-label="Photos et vidéos">
        <div class="relative">

            {{-- Mobile : carrousel plein largeur --}}
            <div class="relative lg:hidden">
                <div x-ref="track" x-on:scroll.debounce.40ms="onScroll()"
                    class="no-scrollbar flex aspect-[4/3] max-h-[68vh] w-full snap-x snap-mandatory overflow-x-auto overscroll-x-contain bg-navy">
                    @forelse ($items as $i => $item)
                        <button type="button" x-on:click="open({{ $i }})" wire:key="m-slide-{{ $i }}"
                            class="relative h-full w-full shrink-0 snap-center snap-always overflow-hidden"
                            aria-label="Agrandir {{ $item['type'] === 'video' ? 'la vidéo' : 'la photo '.($i + 1) }}">
                            @if ($item['thumb'])
                                <img src="{{ $item['thumb'] }}" alt="{{ $item['alt'] }}" width="{{ $item['width'] ?? 800 }}" height="{{ $item['height'] ?? 600 }}" class="size-full object-cover"
                                    @if ($item['srcset']) srcset="{{ $item['srcset'] }}" sizes="100vw" @endif
                                    @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif decoding="async">
                            @elseif ($item['type'] === 'video')
                                {{-- Vidéo sans miniature : image tirée de la vidéo elle-même (#t = position) --}}
                                <video src="{{ $item['src'] }}#t=0.5" preload="metadata" muted playsinline tabindex="-1" aria-hidden="true"
                                    class="pointer-events-none size-full object-cover"></video>
                            @else
                                <span class="flex size-full items-center justify-center text-white/40">@icon('film', 'outline', 'size-14')</span>
                            @endif
                            @if ($item['type'] === 'video')
                                <span class="absolute inset-0 flex items-center justify-center bg-navy/20">
                                    <span class="flex size-16 items-center justify-center rounded-full bg-white/90 text-primary shadow-lg">
                                        @icon('play', 'solid', 'ml-1 size-8')
                                    </span>
                                </span>
                            @endif
                        </button>
                    @empty
                        <div class="flex size-full items-center justify-center bg-primary-light text-primary/40">
                            @icon($p->type->icon(), 'outline', 'size-16')
                        </div>
                    @endforelse
                </div>

                @if ($count > 1)
                    <span class="pointer-events-none absolute right-3 bottom-9 rounded-full bg-navy/70 px-2.5 py-1 text-xs font-semibold text-white tabular-nums backdrop-blur-sm">
                        <span x-text="index + 1">1</span>/{{ $count }}
                    </span>
                @endif
            </div>

            {{-- Desktop : grande image + 4 vignettes --}}
            @if ($count)
                <div class="hidden h-[30rem] grid-cols-4 grid-rows-2 gap-2 overflow-hidden rounded-3xl lg:grid">
                    @foreach (array_slice($items, 0, 5) as $i => $item)
                        <button type="button" x-on:click="open({{ $i }})"
                            @class([
                                'group relative overflow-hidden bg-primary-light',
                                'col-span-2 row-span-2' => $i === 0 || $count === 1,
                                'col-span-4' => $count === 1,
                                'col-span-2' => $i > 0 && $count === 2,
                                'row-span-2' => $i > 0 && $count === 2,
                            ])
                            aria-label="Agrandir {{ $item['type'] === 'video' ? 'la vidéo' : 'la photo '.($i + 1) }}">
                            @if ($item['thumb'])
                                <img src="{{ $item['thumb'] }}" alt="{{ $item['alt'] }}" width="{{ $item['width'] ?? 800 }}" height="{{ $item['height'] ?? 600 }}" @if ($i > 0) loading="lazy" @else fetchpriority="high" @endif decoding="async"
                                    @if ($item['srcset']) srcset="{{ $item['srcset'] }}" sizes="{{ $i === 0 ? '(min-width: 1280px) 620px, 50vw' : '(min-width: 1280px) 310px, 25vw' }}" @endif
                                    class="size-full object-cover transition duration-500 group-hover:scale-105">
                            @elseif ($item['type'] === 'video')
                                <video src="{{ $item['src'] }}#t=0.5" preload="metadata" muted playsinline tabindex="-1" aria-hidden="true"
                                    class="pointer-events-none size-full bg-navy object-cover"></video>
                            @else
                                <span class="flex size-full items-center justify-center bg-navy text-white/40">@icon('film', 'outline', 'size-12')</span>
                            @endif
                            <span class="absolute inset-0 bg-navy/0 transition group-hover:bg-navy/10"></span>
                            @if ($item['type'] === 'video')
                                <span class="absolute inset-0 flex items-center justify-center">
                                    <span class="flex size-14 items-center justify-center rounded-full bg-white/90 text-primary shadow-lg">@icon('play', 'solid', 'ml-1 size-7')</span>
                                </span>
                            @endif
                            @if ($i === 4 && $count > 5)
                                <span class="absolute inset-0 flex items-center justify-center bg-navy/55 text-lg font-bold text-white">+{{ $count - 5 }}</span>
                            @endif
                        </button>
                    @endforeach
                </div>

                <button type="button" x-on:click="open(0)"
                    class="press absolute right-4 bottom-4 hidden items-center gap-2 rounded-xl bg-white px-4 py-2 text-sm font-semibold text-navy shadow-md hover:bg-page lg:inline-flex">
                    @icon('squares-2x2', 'mini', 'size-4')
                    Voir les {{ $imageCount }} photos{{ $videos->count() ? ' et '.$videos->count().' vidéo'.($videos->count() > 1 ? 's' : '') : '' }}
                </button>
            @endif

            {{-- Boutons flottants : retour, partage, favori --}}
            <div class="safe-top pointer-events-none absolute inset-x-0 top-0 flex items-start justify-between p-3 lg:p-4">
                <button type="button" x-on:click="window.immoBack(@js(route('properties.index')))" class="{{ $floating }} pointer-events-auto" aria-label="Retour">
                    @icon('arrow-left', 'outline', 'size-5')
                </button>

                <div class="pointer-events-auto flex gap-2">
                    {{-- Partage : Web Share API, sinon menu (copier / WhatsApp / Facebook) --}}
                    <div class="relative"
                        x-data="{
                            menu: false,
                            async share() {
                                const shared = await window.shareListing({ title: @js($shareTitle), text: @js($shareText), url: @js($shortUrl), image: @js($shareImage) });
                                if (! shared) this.menu = ! this.menu;
                            },
                            async copy() {
                                try { await navigator.clipboard.writeText(@js($url)); }
                                catch (e) {
                                    const input = document.createElement('input');
                                    input.value = @js($url);
                                    document.body.appendChild(input);
                                    input.select();
                                    document.execCommand('copy');
                                    input.remove();
                                }
                                this.menu = false;
                                window.toast('Lien copié.');
                            },
                        }"
                        x-on:click.outside="menu = false" x-on:keydown.escape.window="menu = false">
                        <button type="button" x-on:click="share()" class="{{ $floating }}" aria-label="Partager l'annonce" :aria-expanded="menu.toString()">
                            @icon('arrow-up-on-square', 'outline', 'size-5')
                        </button>
                        <div x-show="menu" x-cloak x-transition.origin.top.right
                            class="absolute right-0 z-20 mt-2 w-56 rounded-2xl bg-white p-1.5 shadow-lg ring-1 ring-line">
                            <button type="button" x-on:click="copy()" class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm font-medium text-navy hover:bg-slate-50">
                                @icon('link', 'outline', 'size-5 text-muted') Copier le lien
                            </button>
                            <a href="https://wa.me/?text={{ rawurlencode($shareText.' '.$shortUrl) }}" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-navy hover:bg-slate-50">
                                @icon('chat-bubble-oval-left', 'outline', 'size-5 text-[#25D366]') WhatsApp
                            </a>
                            <a href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($url) }}" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-navy hover:bg-slate-50">
                                @icon('globe-alt', 'outline', 'size-5 text-[#1877F2]') Facebook
                            </a>
                        </div>
                    </div>

                    {{-- Favori --}}
                    <button type="button"
                        x-data="{ fav: @js($isFav), pop: false }"
                        x-on:favorite-toggled.window="$event.detail.id === {{ $p->id }} && (fav = $event.detail.added, pop = fav)"
                        x-on:click="fav = ! fav; pop = false; $nextTick(() => pop = fav); $wire.toggleFavorite({{ $p->id }}).then(r => fav = r === true)"
                        :aria-pressed="fav.toString()" :aria-label="fav ? 'Retirer des favoris' : 'Ajouter aux favoris'"
                        class="{{ $floating }}">
                        <svg viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"
                            :class="[fav ? 'fill-danger text-danger' : 'fill-transparent text-navy', pop ? 'animate-heart-pop' : '']"
                            class="size-5 transition-colors {{ $isFav ? 'fill-danger text-danger' : 'fill-transparent text-navy' }}">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>
    </section>

    {{-- ============================ CONTENU ============================ --}}
    <div class="relative z-10 -mt-6 rounded-t-3xl bg-page lg:mt-0 lg:rounded-none">
        <div class="mx-auto max-w-7xl px-4 pt-6 lg:grid lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-10 lg:px-8 lg:pt-8">
            <div class="space-y-5 lg:space-y-6">

                {{-- Statut --}}
                @if ($rented)
                    <div class="flex items-start gap-3 rounded-2xl bg-navy px-4 py-3.5 text-sm text-white" role="status">
                        @icon('key', 'outline', 'mt-px size-5 shrink-0 text-white/80')
                        <p><span class="block font-bold">Ce logement a été loué.</span>
                            <span class="text-white/80">Il n'est plus disponible. Découvrez les logements similaires ci-dessous ou
                                <a href="{{ \App\Services\Seo\LandingPage::forProperty($p)->url() }}" wire:navigate class="font-semibold text-white underline">toutes les annonces {{ \App\Services\Seo\LandingPage::forProperty($p)->place() }}</a>.</span></p>
                    </div>
                @elseif ($p->status !== PropertyStatus::Publie)
                    <div @class([
                        'flex items-start gap-3 rounded-2xl px-4 py-3 text-sm font-medium',
                        'bg-warning-light text-amber-800' => $p->status === PropertyStatus::Reserve,
                        'bg-slate-100 text-muted' => $p->status !== PropertyStatus::Reserve,
                    ])>
                        @icon('information-circle', 'outline', 'mt-px size-5 shrink-0')
                        <p>
                            @if ($p->status === PropertyStatus::Reserve)
                                Ce logement est actuellement réservé. Écrivez-nous pour être prévenu s'il se libère.
                            @else
                                {{ $p->status->label() }} — aperçu visible uniquement par vous{{ $isAdmin ? ' (administrateur)' : '' }}.
                            @endif
                        </p>
                    </div>
                @endif

                {{-- Infos principales --}}
                <header>
                    <x-seo.breadcrumbs :items="$seo->breadcrumbs" class="mb-3 text-xs" />

                    <div class="mb-2 flex flex-wrap items-center gap-2">
                        @unless ($rented)
                            <x-badge :variant="$p->isAvailableNow() ? 'success' : 'primary'">{{ $p->availabilityLabel() }}</x-badge>
                        @endunless
                        <x-badge variant="neutral">{{ trim($p->type->label().' '.($p->roomsLabel() ?? '')) }}</x-badge>
                        @unless ($rented)<x-badge-avantage :property="$p" />@endunless
                        @if ($p->furnished) <x-badge variant="primary">Meublé</x-badge> @endif
                    </div>

                    <p class="text-2xl font-bold text-primary lg:text-3xl">{{ $p->formatted_price }}</p>
                    <h1 class="mt-1 text-xl leading-snug font-bold text-navy lg:text-2xl">{{ $p->title }}</h1>

                    <p class="mt-2 flex items-center gap-1.5 text-sm text-muted">
                        @icon('map-pin', 'mini', 'size-4 shrink-0 text-primary')
                        {{ $p->location }}@if ($p->address) <span class="text-slate-400">·</span> {{ $p->address }}@endif
                    </p>

                    <dl class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
                        <div class="flex items-center gap-1"><dt class="sr-only">Référence</dt>@icon('hashtag', 'micro', 'size-3.5')<dd class="font-mono font-semibold">{{ $p->reference }}</dd></div>
                        @if ($p->published_at)
                            <div class="flex items-center gap-1"><dt class="sr-only">Publiée</dt>@icon('calendar', 'micro', 'size-3.5')<dd>Publiée {{ $p->published_at->diffForHumans() }}</dd></div>
                        @endif
                        <div class="flex items-center gap-1"><dt class="sr-only">Vues</dt>@icon('eye', 'micro', 'size-3.5')<dd>{{ number_format($p->views_count, 0, ',', ' ') }} {{ $p->views_count > 1 ? 'vues' : 'vue' }}</dd></div>
                    </dl>
                </header>

                {{-- Coût d'entrée : tableau ; comparaison et économie seulement sur les logements EnPix --}}
                <x-cout-entree :property="$p" />

                {{-- Visite à prix réduit (logements EnPix uniquement) --}}
                @if ($p->offre_visite_reduite && ! $rented)
                    @php $o = \App\Support\Offre::class; @endphp
                    <section class="rounded-2xl bg-gradient-to-br from-primary to-sky-500 p-4 text-white shadow-sm lg:p-5" aria-labelledby="visit-title">
                        <h2 id="visit-title" class="flex items-center gap-2 font-bold">@icon('key', 'outline', 'size-5') Visiter ce logement</h2>
                        <p class="mt-1.5 text-sm text-white/90">
                            <strong class="text-white">{{ $o::fcfa($o::visitePremiere()) }}</strong> la première visite, puis <strong class="text-white">{{ $o::fcfa($o::visiteSuivante()) }}</strong> par logement suivant
                            (au lieu de {{ $o::fcfa($o::visiteMarche()) }} par maison en général ailleurs).
                        </p>
                        <div class="mt-4 flex flex-wrap items-center gap-3">
                            @unless ($isOwner)
                                <button type="button" wire:click="requestVisit" wire:loading.attr="disabled" wire:target="requestVisit"
                                    class="press inline-flex h-11 items-center gap-2 rounded-xl bg-white px-5 text-sm font-bold text-primary shadow hover:bg-primary-light disabled:opacity-70">
                                    @icon('calendar-days', 'mini', 'size-5') Programmer une visite
                                </button>
                            @endunless
                            <a href="{{ route('advantages') }}" wire:navigate class="text-sm font-semibold text-white underline underline-offset-2">Comment ça marche ?</a>
                        </div>
                    </section>
                @endif

                {{-- Caractéristiques --}}
                <section aria-labelledby="specs-title" class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 lg:p-5">
                    <h2 id="specs-title" class="mb-3 font-bold text-navy">Caractéristiques</h2>
                    <dl class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @foreach ($specs as $spec)
                            <div class="flex items-center gap-3 rounded-xl bg-page px-3 py-2.5">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-light text-primary">
                                    @if (str_starts_with($spec['icon'], 'flux:'))
                                        @icon(substr($spec['icon'], 5), 'outline', 'size-5')
                                    @else
                                        <x-dynamic-component :component="'icons.'.$spec['icon']" class="size-5" />
                                    @endif
                                </span>
                                <div class="min-w-0">
                                    <dt class="text-xs text-muted">{{ $spec['label'] }}</dt>
                                    <dd class="truncate text-sm font-semibold text-navy">{{ $spec['value'] }}</dd>
                                </div>
                            </div>
                        @endforeach
                    </dl>
                </section>

                {{-- Équipements --}}
                @if ($features->isNotEmpty())
                    <section aria-labelledby="features-title" class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 lg:p-5">
                        <h2 id="features-title" class="mb-3 font-bold text-navy">Équipements</h2>
                        <ul class="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-3">
                            @foreach ($features as $feature)
                                <li class="flex items-center gap-2.5 text-sm text-navy">
                                    @icon($feature->icon(), 'outline', 'size-5 shrink-0 text-primary')
                                    {{ $feature->label() }}
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                {{-- Description --}}
                <section aria-labelledby="description-title" class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 lg:p-5"
                    x-data="{ expanded: false, long: false }" x-init="$nextTick(() => long = $refs.body.scrollHeight > 200)">
                    <h2 id="description-title" class="mb-3 font-bold text-navy">Description</h2>
                    <div class="relative">
                        <div x-ref="body" :class="expanded || ! long ? '' : 'max-h-48 overflow-hidden'"
                            class="text-[15px] leading-relaxed whitespace-pre-line text-navy/85">{{ $p->description }}</div>
                        <div x-show="long && ! expanded" class="pointer-events-none absolute inset-x-0 bottom-0 h-16 bg-gradient-to-t from-card to-transparent"></div>
                    </div>
                    <button type="button" x-show="long" x-cloak x-on:click="expanded = ! expanded" :aria-expanded="expanded.toString()"
                        class="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">
                        <span x-text="expanded ? 'Réduire' : 'Lire la suite'">Lire la suite</span>
                        @icon('chevron-down', 'micro', 'size-4 transition-transform', ':class="expanded && \'rotate-180\'"')
                    </button>
                </section>

                {{-- Alertes : suivre l'annonceur (identité jamais affichée) --}}
                @if ($this->canFollow)
                    <section class="flex items-center gap-3 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 lg:p-5" aria-label="Alertes">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary-light text-primary">@icon('bell-alert', 'outline', 'size-6')</span>
                        <p class="min-w-0 flex-1 text-sm text-navy">
                            <span class="block font-semibold">Ses prochaines annonces vous intéressent ?</span>
                            <span class="text-muted">Recevez une notification dès que cet annonceur publie un nouveau bien.</span>
                        </p>
                        @if ($this->isFollowing)
                            <x-button variant="outline" size="sm" icon="check" wire:click="toggleFollow" loading="toggleFollow" aria-pressed="true">Suivi</x-button>
                        @else
                            <x-button size="sm" icon="plus" wire:click="toggleFollow" loading="toggleFollow" aria-pressed="false">Suivre</x-button>
                        @endif
                    </section>
                    @if ($this->isFollowing)
                        {{-- Pour être prévenu même application fermée --}}
                        <x-push-prompt message="Activez les notifications pour être prévenu même application fermée." />
                    @endif
                @endif

                {{-- Vidéos --}}
                @if ($videos->isNotEmpty())
                    <section aria-labelledby="videos-title" class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 lg:p-5">
                        <h2 id="videos-title" class="mb-3 font-bold text-navy">Vidéo{{ $videos->count() > 1 ? 's' : '' }}</h2>
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($videos as $video)
                                {{-- Avec miniature : rien n'est téléchargé avant la lecture. Sans : 1re image chargée (#t). --}}
                                <video controls playsinline webkit-playsinline
                                    @if ($video['poster']) poster="{{ $video['poster'] }}" preload="none" @else preload="metadata" @endif
                                    class="aspect-video w-full rounded-xl bg-navy object-cover">
                                    <source src="{{ $video['src'] }}{{ $video['poster'] ? '' : '#t=0.5' }}">
                                    Votre navigateur ne lit pas les vidéos HTML5.
                                </video>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- Le quartier : accès, transports, proximité, fiche du quartier --}}
                <x-quartier :property="$p" />

                {{-- Localisation --}}
                <section aria-labelledby="map-title" class="overflow-hidden rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
                    <div class="flex items-center justify-between gap-3 p-4 lg:p-5">
                        <div>
                            <h2 id="map-title" class="font-bold text-navy">Localisation</h2>
                            <p class="text-sm text-muted">{{ $p->quartier }}, {{ $p->commune }} — {{ $p->city }}</p>
                        </div>
                        <a href="{{ $mapLink }}" target="_blank" rel="noopener" class="inline-flex shrink-0 items-center gap-1 text-sm font-semibold text-primary hover:underline">
                            Itinéraire @icon('arrow-top-right-on-square', 'micro', 'size-4')
                        </a>
                    </div>
                    @if ($hasCoords)
                        <iframe src="{{ $mapSrc }}" title="Carte : {{ $p->location }}" loading="lazy" referrerpolicy="no-referrer"
                            class="block h-64 w-full border-0 lg:h-80"></iframe>
                    @else
                        <div class="flex h-40 items-center justify-center gap-3 bg-gradient-to-br from-primary-light to-page px-6 text-center">
                            <span class="flex size-12 items-center justify-center rounded-full bg-white text-primary shadow-sm">@icon('map-pin', 'outline', 'size-6')</span>
                            <p class="text-sm text-muted"><span class="block text-base font-bold text-navy">{{ $p->commune }}</span>L'adresse exacte vous sera communiquée lors de la visite.</p>
                        </div>
                    @endif
                </section>
            </div>

            {{-- Contact (desktop) --}}
            <aside class="hidden lg:sticky lg:top-24 lg:block">
                <div class="rounded-2xl bg-card p-5 shadow-sm ring-1 ring-line/60">
                    <p class="text-sm text-muted">{{ $priceLabel }}</p>
                    <p class="text-2xl font-bold text-primary">{{ $p->formatted_price }}</p>
                    @if ($p->entry_cost)
                        <p class="mt-1 text-sm text-muted">Pour entrer : <span class="font-semibold text-navy">{{ Property::money($p->entry_cost) }}</span></p>
                        @if ($p->offre_frais_reduits && $p->offre_economie && ! $rented)
                            <p class="mt-1 text-sm font-semibold text-[#16A34A]">Vous économisez {{ \App\Support\Offre::fcfa($p->offre_economie) }} avec EnPix</p>
                        @endif
                    @endif
                    @unless ($rented)
                        <p class="mt-1 text-sm font-medium {{ $p->isAvailableNow() ? 'text-success' : 'text-navy' }}">{{ $p->availabilityLabel() }}</p>
                    @endunless

                    <div class="mt-5 space-y-2.5">
                        @include('livewire.pages.partials.chat-button', ['block' => true])
                        @unless ($isOwner)
                            {{-- Toujours le numéro de l'agence EnPix (AGENCY_PHONE), jamais celui du vendeur --}}
                            <x-button variant="outline" block :href="'tel:'.PhoneNumber::e164($phone)" :navigate="false" icon="phone">
                                Appeler {{ $phone }}
                            </x-button>
                            <x-button variant="ghost" block :href="$whatsapp" :navigate="false" target="_blank" rel="noopener" icon="chat-bubble-oval-left">WhatsApp</x-button>
                        @endunless
                    </div>

                    <p class="mt-4 flex items-start gap-2 text-xs leading-relaxed text-muted">
                        @icon('shield-check', 'mini', 'size-4 shrink-0 text-success')
                        Annonce vérifiée par notre équipe. Ne versez jamais d'argent avant d'avoir visité le logement.
                    </p>
                </div>
            </aside>
        </div>

        {{-- Biens similaires : chargés quand la section approche de l'écran --}}
        @if ($isAdmin)
            {{-- Admin sur le site public : accès direct à l'édition --}}
            <a href="{{ route('admin.properties.edit', $p) }}"
                class="press fixed right-4 bottom-[calc(6rem+env(safe-area-inset-bottom))] z-40 inline-flex items-center gap-2 rounded-full bg-navy px-4 py-3 text-sm font-semibold text-white shadow-lg hover:bg-navy/90 lg:bottom-6">
                @icon('pencil-square', 'outline', 'size-5') Modifier cette annonce
            </a>
        @endif
        {{-- Annonce louée : logements similaires affichés tout de suite ; sinon chargés à l'approche --}}
        @livewire(\App\Livewire\Property\SimilarProperties::class, ['property' => $p, 'lazy' => ! $rented], key('similar-'.$p->id))

        {{-- Maillage interne : commune, quartier, type, type + pièces, guides --}}
        <nav class="mx-auto mt-10 max-w-7xl px-4 pb-6 lg:px-8" aria-label="Recherches liées">
            <h2 class="mb-3 text-sm font-bold text-navy">Voir aussi</h2>
            <ul class="flex flex-wrap gap-2 text-sm">
                @foreach ($this->landingLinks as $link)
                    <li><a href="{{ $link['url'] }}" wire:navigate class="press inline-flex rounded-full bg-white px-3.5 py-2 font-medium text-navy ring-1 ring-line hover:text-primary hover:ring-primary/40">{{ $link['label'] }}</a></li>
                @endforeach
            </ul>
            @if ($this->guides->isNotEmpty())
                <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach ($this->guides as $guide)
                        <li>
                            <a href="{{ $guide->url() }}" wire:navigate class="flex h-full items-start gap-3 rounded-2xl bg-white p-4 ring-1 ring-line/60 hover:ring-primary/40">
                                @icon('book-open', 'outline', 'size-5 shrink-0 text-primary')
                                <span><span class="block text-xs font-semibold text-primary">Guide · {{ $guide->categoryLabel() }}</span><span class="font-semibold text-navy">{{ $guide->title }}</span></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </nav>
    </div>

    {{-- ============================ BARRE D'ACTION (mobile) ============================ --}}
    <div class="safe-bottom fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white/95 backdrop-blur-lg lg:hidden">
        <div class="flex items-center gap-3 px-4 py-3">
            <div class="min-w-0 flex-1">
                <p class="truncate text-base leading-tight font-bold text-primary">{{ $p->formatted_price }}</p>
                <p class="truncate text-xs text-muted">{{ \App\Support\ResponseTime::label() ?? $p->reference.' · '.$p->commune }}</p>
            </div>
            @unless ($isOwner)
                <x-button variant="outline" :href="'tel:'.PhoneNumber::e164($phone)" :navigate="false" icon="phone" class="px-3.5" aria-label="Appeler l'agence">
                    <span class="hidden min-[400px]:inline">Appeler</span>
                </x-button>
            @endunless
            @include('livewire.pages.partials.chat-button', ['block' => false])
        </div>
    </div>
</div>
