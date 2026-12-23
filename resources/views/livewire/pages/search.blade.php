@use('App\Enums\PropertyType')
@use('App\Livewire\Pages\Search')
@use('App\Models\Property')

@php
    $landing = $this->landing;
    $content = $this->content;
    $stats = $content->stats();
    $properties = $this->properties;
    $total = $this->total;
    $active = $this->activeFilters;
    $links = $this->links;
    $budget = $this->budgetRange;
    $faq = $page === 1 ? $content->faq() : [];
    $filterTargets = 'q,offer,minPrice,maxPrice,maxEntry,furnished,availableNow,individualMeter,parking,guard,sort,resetFilters,removeFilter';

    $chip = 'press inline-flex cursor-pointer items-center justify-center rounded-full border px-3.5 py-2 text-sm font-semibold transition-colors';
    $chipOn = 'peer-checked:border-primary peer-checked:bg-primary peer-checked:text-white';
    $chipOff = 'border-line bg-white text-navy hover:border-primary/40';
    $toggle = 'relative h-7 w-12 shrink-0 rounded-full bg-slate-200 transition-colors after:absolute after:top-0.5 after:left-0.5 after:size-6 after:rounded-full after:bg-white after:shadow-sm after:transition-transform peer-checked:bg-primary peer-checked:after:translate-x-5 peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20';
    $field = 'form-input h-11 w-full rounded-xl border-line text-base text-navy tabular-nums placeholder:text-slate-400 focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm';
@endphp

<div
    x-data="{ sheet: false }"
    x-effect="document.documentElement.classList.toggle('overflow-hidden', sheet)"
    x-on:keydown.escape.window="sheet = false"
    x-on:livewire:navigating.window="document.documentElement.classList.remove('overflow-hidden')"
    class="mx-auto max-w-7xl px-4 pt-4 lg:px-8 lg:pt-8"
>
    {{-- ======================= En-tête (rendu serveur : H1 unique, texte, chiffres) ======================= --}}
    <header class="mb-4 lg:mb-6">
        <x-seo.breadcrumbs :items="$landing->breadcrumbs()" class="mb-2 hidden sm:block" />

        <h1 class="text-xl font-bold text-navy lg:text-3xl">{{ $content->h1() }}@if ($page > 1)<span class="font-medium text-muted"> – page {{ $page }}</span>@endif</h1>

        @if ($page === 1)
            <p class="mt-2 max-w-3xl text-sm leading-relaxed text-muted lg:text-base">{{ $content->intro() }}</p>

            {{-- Fiche du quartier (saisie par l'admin) --}}
            @if (($sheet = $content->neighborhood())?->hasContent())
                <div class="mt-3 max-w-3xl rounded-2xl bg-white p-4 text-sm ring-1 ring-line/60">
                    @if ($sheet->ambiance)<p class="font-semibold text-navy">{{ $sheet->ambiance }}</p>@endif
                    @if ($sheet->description)<p class="mt-1 leading-relaxed whitespace-pre-line text-muted">{{ $sheet->description }}</p>@endif
                    @if (! empty($sheet->highlights))
                        <ul class="mt-2 flex flex-wrap gap-2">
                            @foreach ($sheet->highlights as $h)<li class="rounded-full bg-success-light px-3 py-1 text-xs font-semibold text-success">{{ $h }}</li>@endforeach
                        </ul>
                    @endif
                </div>
            @endif
        @endif

        @if ($stats['count'])
            <dl class="mt-3 flex flex-wrap gap-2 text-xs">
                <div class="rounded-full bg-white px-3 py-1.5 ring-1 ring-line/70"><dt class="sr-only">Annonces</dt><dd><span class="font-bold text-navy">{{ $stats['count'] }}</span> <span class="text-muted">{{ $stats['count'] > 1 ? 'annonces' : 'annonce' }}</span></dd></div>
                @if ($stats['min'] && $stats['max'])
                    <div class="rounded-full bg-white px-3 py-1.5 ring-1 ring-line/70"><dt class="inline text-muted">Loyers : </dt><dd class="inline font-semibold text-navy">{{ $stats['min'] === $stats['max'] ? Property::money($stats['min']) : Property::money($stats['min']).' – '.Property::money($stats['max']) }}</dd></div>
                @endif
                @if ($stats['avg'] && $stats['min'] !== $stats['max'])
                    <div class="rounded-full bg-white px-3 py-1.5 ring-1 ring-line/70"><dt class="inline text-muted">Moyenne : </dt><dd class="inline font-semibold text-navy">≈ {{ Property::money($stats['avg']) }}</dd></div>
                @endif
                @if ($stats['entry_min'])
                    <div class="rounded-full bg-white px-3 py-1.5 ring-1 ring-line/70"><dt class="inline text-muted">Pour entrer : </dt><dd class="inline font-semibold text-navy">dès {{ Property::money($stats['entry_min']) }}</dd></div>
                @endif
            </dl>
        @endif
    </header>

    {{-- ======================= Barre d'outils ======================= --}}
    <div class="sticky top-[calc(4rem_+_env(safe-area-inset-top))] z-30 -mx-4 mb-4 bg-page/90 px-4 py-2 backdrop-blur-lg lg:static lg:mx-0 lg:bg-transparent lg:p-0 lg:backdrop-blur-none">
        <div class="flex gap-2">
            <label class="relative flex-1">
                <span class="sr-only">Rechercher</span>
                @icon('magnifying-glass', 'outline', 'pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-slate-400')
                <input type="search" wire:model.live.debounce.400ms="q" placeholder="Quartier, référence, mot-clé…" enterkeyhint="search"
                    class="form-input h-11 w-full rounded-xl border-line bg-white pr-4 pl-11 text-base text-navy shadow-sm placeholder:text-slate-400 focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
            </label>

            <button type="button" x-on:click="sheet = true"
                class="press relative flex h-11 shrink-0 items-center gap-2 rounded-xl bg-white px-3.5 text-sm font-semibold text-navy shadow-sm ring-1 ring-line lg:hidden"
                aria-haspopup="dialog">
                @icon('adjustments-horizontal', 'outline', 'size-5')
                Filtres
                @if (count($active))
                    <span class="flex size-5 items-center justify-center rounded-full bg-primary text-[11px] font-bold text-white">{{ count($active) }}</span>
                @endif
            </button>

            <label class="hidden sm:block">
                <span class="sr-only">Trier par</span>
                <select wire:model.live="sort" class="form-select h-11 rounded-xl border-line bg-white pr-10 text-sm font-semibold text-navy shadow-sm focus:border-primary focus:ring-4 focus:ring-primary/15">
                    @foreach (Search::SORTS as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </div>

    <div class="lg:grid lg:grid-cols-[17.5rem_1fr] lg:items-start lg:gap-8">

        {{-- ======================= Filtres : bottom sheet (mobile) / sidebar (desktop) ======================= --}}
        <div x-show="sheet" x-cloak x-transition.opacity.duration.200ms x-on:click="sheet = false"
            class="fixed inset-0 z-[65] bg-navy/40 backdrop-blur-sm lg:hidden" aria-hidden="true"></div>

        <aside
            :data-open="sheet"
            :aria-modal="sheet ? 'true' : null"
            :role="sheet ? 'dialog' : null"
            aria-label="Filtres de recherche"
            class="invisible fixed inset-x-0 bottom-0 z-[70] flex max-h-[88dvh] translate-y-full flex-col rounded-t-3xl bg-white shadow-lg transition-[transform,visibility] duration-300 ease-out data-[open=true]:visible data-[open=true]:translate-y-0
                   lg:visible lg:sticky lg:top-24 lg:z-auto lg:max-h-[calc(100dvh-7rem)] lg:translate-y-0 lg:rounded-2xl lg:shadow-sm lg:ring-1 lg:ring-line/60"
        >
            <div class="flex justify-center pt-3 lg:hidden" aria-hidden="true">
                <span class="h-1.5 w-10 rounded-full bg-slate-200"></span>
            </div>

            <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-3 lg:py-4">
                <h2 class="text-base font-bold text-navy">Filtres</h2>
                <div class="flex items-center gap-1">
                    @if (count($active))
                        <button type="button" wire:click="resetFilters" class="rounded-lg px-2 py-1 text-sm font-semibold text-primary hover:bg-primary-light">Réinitialiser</button>
                    @endif
                    <button type="button" x-on:click="sheet = false" class="press -mr-2 flex size-10 items-center justify-center rounded-full text-muted hover:bg-slate-100 lg:hidden" aria-label="Fermer les filtres">
                        @icon('x-mark', 'outline', 'size-5')
                    </button>
                </div>
            </div>

            <div class="flex-1 space-y-6 overflow-y-auto overscroll-contain px-5 py-5">
                {{-- Avantages EnPix (logements gérés par l'agence) --}}
                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-gradient-to-br from-primary-light to-white p-3.5 ring-1 ring-primary/25">
                    <span>
                        <span class="flex items-center gap-1.5 text-sm font-bold text-navy">@icon('sparkles', 'mini', 'size-4 text-primary') Avantages EnPix uniquement</span>
                        <span class="block text-xs text-muted">Frais d'agence {{ \App\Support\Offre::pourcentageTexte() }} · visite dès {{ \App\Support\Offre::fcfa(\App\Support\Offre::visitePremiere(), true) }}</span>
                    </span>
                    <input type="checkbox" wire:model.live="offer" class="peer sr-only">
                    <span class="{{ $toggle }}"></span>
                </label>

                {{-- Commune (change de page : /location/{commune}) --}}
                <div>
                    <label for="filter-commune" class="mb-2 block text-sm font-semibold text-navy">Commune</label>
                    <select id="filter-commune" wire:model.live="communeChoice" class="form-select h-11 w-full rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                        <option value="">Tout Abidjan</option>
                        @foreach (config('location.communes') as $slug => $name)
                            <option value="{{ $slug }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    @if ($landing->quartier)
                        <p class="mt-1.5 text-xs text-muted">Quartier : <span class="font-semibold text-navy">{{ $landing->quartier }}</span>
                            · <a href="{{ (new \App\Services\Seo\LandingPage($landing->communeSlug))->url() }}" wire:navigate class="font-semibold text-primary hover:underline">toute la commune</a></p>
                    @endif
                </div>

                {{-- Type --}}
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-navy">Type de logement</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (['' => 'Tous', ...PropertyType::options()] as $value => $label)
                            <label>
                                <input type="radio" wire:model.live="typeChoice" value="{{ $value }}" class="peer sr-only">
                                <span class="{{ $chip }} {{ $chipOff }} {{ $chipOn }} peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                {{-- Pièces (appartement, maison basse, villa, duplex) --}}
                @if ($landing->type?->hasRoomVariants())
                    <fieldset>
                        <legend class="mb-2 text-sm font-semibold text-navy">Nombre de pièces</legend>
                        <div class="grid grid-cols-5 gap-1.5">
                            @foreach (['' => 'Tout', '2' => '2', '3' => '3', '4' => '4', '5' => '5+'] as $value => $label)
                                <label>
                                    <input type="radio" wire:model.live="roomsChoice" value="{{ $value }}" class="peer sr-only">
                                    <span class="{{ $chip }} {{ $chipOff }} {{ $chipOn }} w-full px-0 peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                {{-- Budget loyer : curseur min / max --}}
                <fieldset
                    x-data="{
                        lo: {{ (int) preg_replace('/\D/', '', $minPrice) ?: 0 }},
                        hi: {{ (int) preg_replace('/\D/', '', $maxPrice) ?: $budget['max'] }},
                        max: {{ $budget['max'] }},
                        fmt(v) { return new Intl.NumberFormat('fr-FR').format(v) + ' FCFA' },
                        commit() {
                            if (this.lo > this.hi) [this.lo, this.hi] = [this.hi, this.lo];
                            $wire.set('minPrice', this.lo > 0 ? String(this.lo) : '', false);
                            $wire.set('maxPrice', this.hi < this.max ? String(this.hi) : '');
                        },
                    }"
                >
                    <legend class="mb-1 text-sm font-semibold text-navy">Loyer mensuel</legend>
                    <p class="mb-3 text-sm text-muted tabular-nums"><span x-text="fmt(lo)">{{ Property::money((int) $minPrice) }}</span> – <span x-text="hi >= max ? fmt(max) + ' et +' : fmt(hi)"></span></p>
                    <div class="relative h-6">
                        <div class="absolute top-1/2 h-1.5 w-full -translate-y-1/2 rounded-full bg-slate-200"></div>
                        <div class="absolute top-1/2 h-1.5 -translate-y-1/2 rounded-full bg-primary" :style="`left:${lo / max * 100}%; right:${100 - hi / max * 100}%`"></div>
                        <input type="range" min="0" :max="max" step="{{ $budget['step'] }}" x-model.number="lo" x-on:change="commit()" aria-label="Loyer minimum"
                            class="range-thumb pointer-events-none absolute inset-0 w-full appearance-none bg-transparent">
                        <input type="range" min="0" :max="max" step="{{ $budget['step'] }}" x-model.number="hi" x-on:change="commit()" aria-label="Loyer maximum"
                            class="range-thumb pointer-events-none absolute inset-0 w-full appearance-none bg-transparent">
                    </div>
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        @foreach ([50000 => '50 000', 100000 => '100 000', 200000 => '200 000', 350000 => '350 000'] as $value => $label)
                            <button type="button" x-on:click="lo = 0; hi = {{ $value }}; commit()"
                                class="press rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-muted hover:bg-primary-light hover:text-primary">≤ {{ $label }}</button>
                        @endforeach
                    </div>
                </fieldset>

                {{-- Coût d'entrée maximum --}}
                <div>
                    <label for="filter-entry" class="mb-1 block text-sm font-semibold text-navy">Coût d'entrée maximum</label>
                    <p class="mb-2 text-xs text-muted">Caution + avance + frais d'agence</p>
                    <input id="filter-entry" type="text" inputmode="numeric" wire:model.live.debounce.600ms="maxEntry" placeholder="Ex. 500 000"
                        x-on:input="$event.target.value = $event.target.value.replace(/\D/g, '')" class="{{ $field }}">
                </div>

                {{-- Critères --}}
                <fieldset class="space-y-3.5">
                    <legend class="mb-2 text-sm font-semibold text-navy">Critères</legend>
                    @foreach ([
                        'availableNow' => 'Disponible maintenant',
                        'furnished' => 'Meublé',
                        'individualMeter' => 'Compteur d\'électricité individuel',
                        'parking' => 'Parking',
                        'guard' => 'Gardien',
                    ] as $prop => $label)
                        <label class="flex cursor-pointer items-center justify-between gap-3">
                            <span class="text-sm text-navy">{{ $label }}</span>
                            <input type="checkbox" wire:model.live="{{ $prop }}" class="peer sr-only">
                            <span class="{{ $toggle }}"></span>
                        </label>
                    @endforeach
                </fieldset>

                {{-- Tri (mobile) --}}
                <div class="sm:hidden">
                    <label for="filter-sort" class="mb-2 block text-sm font-semibold text-navy">Trier par</label>
                    <select id="filter-sort" wire:model.live="sort" class="form-select h-11 w-full rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15">
                        @foreach (Search::SORTS as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="safe-bottom border-t border-line px-5 py-3 lg:hidden">
                <x-button block size="lg" x-on:click="sheet = false">
                    <span wire:loading.remove wire:target="{{ $filterTargets }}">
                        Voir {{ $total }} {{ $total > 1 ? 'logements' : 'logement' }}
                    </span>
                    <span wire:loading wire:target="{{ $filterTargets }}">Recherche…</span>
                </x-button>
            </div>
        </aside>

        {{-- ======================= Résultats ======================= --}}
        <section aria-live="polite" aria-busy="false" wire:loading.attr="aria-busy" wire:target="{{ $filterTargets }}" aria-label="Annonces">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <p class="mr-2 text-sm text-muted">
                    <span class="font-bold text-navy">{{ number_format($total, 0, ',', ' ') }}</span>
                    {{ $total > 1 ? 'logements à louer' : 'logement à louer' }}
                </p>

                @foreach ($active as $name => $label)
                    <button type="button" wire:click="removeFilter('{{ $name }}')" wire:key="chip-{{ $name }}"
                        class="press inline-flex items-center gap-1 rounded-full bg-primary-light py-1 pr-1.5 pl-3 text-xs font-semibold text-primary hover:bg-primary hover:text-white"
                        aria-label="Retirer le filtre {{ $label }}">
                        {{ $label }}
                        @icon('x-mark', 'micro', 'size-3.5')
                    </button>
                @endforeach
            </div>

            @if ($properties->isEmpty())
                <div class="rounded-2xl bg-card px-6 py-12 text-center shadow-sm ring-1 ring-line/60">
                    <svg class="mx-auto mb-5 h-36 w-auto" viewBox="0 0 200 150" fill="none" aria-hidden="true">
                        <ellipse cx="100" cy="135" rx="70" ry="8" fill="#E8EFFF"/>
                        <path d="M40 70 95 28l55 42v58a6 6 0 0 1-6 6H46a6 6 0 0 1-6-6V70Z" fill="#fff" stroke="#E2E8F0" stroke-width="3"/>
                        <path d="M30 76 95 24l65 52" stroke="#1E5EFF" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>
                        <rect x="58" y="82" width="24" height="20" rx="3" fill="#E8EFFF"/>
                        <rect x="82" y="96" width="26" height="38" rx="3" fill="#0B1F44"/>
                        <circle cx="143" cy="96" r="20" fill="#fff" stroke="#1E5EFF" stroke-width="6"/>
                        <path d="m157 110 16 16" stroke="#1E5EFF" stroke-width="7" stroke-linecap="round"/>
                        <path d="M137 96h12" stroke="#64748B" stroke-width="4" stroke-linecap="round"/>
                    </svg>
                    <h2 class="text-lg font-bold text-navy">Aucun logement disponible pour l'instant</h2>
                    <p class="mx-auto mt-1.5 max-w-sm text-sm leading-relaxed text-muted">
                        Élargissez la recherche (commune voisine, budget plus large) ou dites-nous ce que vous cherchez : nous vous prévenons dès qu'un logement correspond.
                    </p>
                    <div class="mt-6 flex flex-wrap justify-center gap-3">
                        @if (count($active))
                            <x-button variant="outline" wire:click="resetFilters" icon="arrow-path">Réinitialiser les filtres</x-button>
                        @endif
                        <x-button :href="'https://wa.me/'.config('immo.whatsapp').'?text='.rawurlencode(config('immo.whatsapp_message'))" :navigate="false" target="_blank" rel="noopener" icon="chat-bubble-left-right">
                            Nous écrire
                        </x-button>
                    </div>
                </div>
            @else
                <div wire:loading.delay.class="opacity-50" wire:target="{{ $filterTargets }}" class="grid gap-4 transition-opacity sm:grid-cols-2 xl:grid-cols-3 lg:gap-6">
                    @foreach ($properties as $property)
                        <div wire:key="result-{{ $property->id }}" @if ($loop->index >= 3) x-reveal="{{ ($loop->index % 3) * 60 }}" @endif>
                            <x-property-card :property="$property" :eager="$loop->index < 2"
                                :favorited="in_array($property->id, $this->favoriteIds)" class="h-full" />
                        </div>
                    @endforeach
                </div>

                {{-- Défilement infini --}}
                <div wire:loading.grid wire:target="loadMore" class="mt-4 gap-4 sm:grid-cols-2 xl:grid-cols-3 lg:mt-6 lg:gap-6">
                    <x-skeleton-card :count="3" />
                </div>

                @if ($this->hasMore)
                    <div wire:key="sentinel-{{ $extraPages }}" x-intersect.margin.400px="$wire.loadMore()" class="h-px" aria-hidden="true"></div>
                @endif

                {{-- Pagination en vrais liens (suivis par les moteurs, utilisables sans JavaScript) --}}
                @if ($this->lastPage > 1)
                    <nav class="mt-8 flex flex-wrap items-center justify-center gap-2 text-sm" aria-label="Pages" wire:loading.remove wire:target="loadMore">
                        @if ($page > 1)
                            <a href="{{ $this->pageUrl($page - 1) }}" rel="prev" wire:navigate class="press rounded-xl bg-white px-4 py-2.5 font-semibold text-navy ring-1 ring-line hover:text-primary">← Précédente</a>
                        @endif
                        @foreach (range(max(1, $page - 2), min($this->lastPage, $this->shownUntilPage() + 2)) as $n)
                            @if ($n >= $page && $n <= $this->shownUntilPage())
                                <span class="rounded-xl bg-primary px-3.5 py-2.5 font-bold text-white" @if ($n === $page) aria-current="page" @endif>{{ $n }}</span>
                            @else
                                <a href="{{ $this->pageUrl($n) }}" wire:navigate class="press rounded-xl bg-white px-3.5 py-2.5 font-semibold text-navy ring-1 ring-line hover:text-primary">{{ $n }}</a>
                            @endif
                        @endforeach
                        @if ($this->hasMore)
                            <a href="{{ $this->pageUrl($this->shownUntilPage() + 1) }}" rel="next" wire:click.prevent="loadMore" class="press rounded-xl bg-white px-4 py-2.5 font-semibold text-navy ring-1 ring-line hover:text-primary">Suivante →</a>
                        @endif
                    </nav>
                @endif
            @endif
        </section>
    </div>

    {{-- ======================= Contenu de la page (rendu serveur) ======================= --}}
    @if ($page === 1 && $content->bottomContent())
        <section class="rich-text mt-12 max-w-3xl">
            {!! \Illuminate\Support\Str::markdown($content->bottomContent(), ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
        </section>
    @endif

    @if ($faq)
        <section class="mt-12 max-w-3xl" aria-labelledby="faq-title">
            <h2 id="faq-title" class="mb-4 text-lg font-bold text-navy lg:text-xl">Questions fréquentes</h2>
            <div class="divide-y divide-line overflow-hidden rounded-2xl bg-white ring-1 ring-line/60">
                @foreach ($faq as $item)
                    <details class="group px-5 py-4" @if ($loop->first) open @endif>
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold text-navy">
                            {{ $item['q'] }}
                            @icon('chevron-down', 'mini', 'size-5 shrink-0 text-muted transition group-open:rotate-180')
                        </summary>
                        <p class="mt-2 text-sm leading-relaxed text-muted">{{ $item['a'] }}</p>
                    </details>
                @endforeach
            </div>
        </section>
    @endif

    <section class="mt-12 grid gap-8 border-t border-line pt-8 pb-4 md:grid-cols-3" aria-label="Recherches proches">
        @if ($links['quartiers'])
            <div>
                <h2 class="mb-3 text-sm font-bold text-navy">Quartiers de {{ $landing->communeName() }}</h2>
                <ul class="flex flex-wrap gap-x-4 gap-y-2 text-sm">
                    @foreach ($links['quartiers'] as $link)
                        <li><a href="{{ $link['url'] }}" wire:navigate class="text-muted hover:text-primary hover:underline">{{ $link['label'] }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if ($links['communes'])
            <div>
                <h2 class="mb-3 text-sm font-bold text-navy">{{ $landing->communeSlug ? 'Communes voisines' : 'Par commune' }}</h2>
                <ul class="space-y-2 text-sm">
                    @foreach ($links['communes'] as $link)
                        <li><a href="{{ $link['url'] }}" wire:navigate class="text-muted hover:text-primary hover:underline">{{ $link['label'] }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div>
            <h2 class="mb-3 text-sm font-bold text-navy">Autres types de logement</h2>
            <ul class="space-y-2 text-sm">
                @foreach ($links['types'] as $link)
                    <li><a href="{{ $link['url'] }}" wire:navigate class="text-muted hover:text-primary hover:underline">{{ $link['label'] }}</a></li>
                @endforeach
            </ul>
        </div>
    </section>

    @if ($this->guides->isNotEmpty())
        <section class="mt-8 pb-4" aria-labelledby="guides-title">
            <h2 id="guides-title" class="mb-3 text-sm font-bold text-navy">Nos guides pour bien louer</h2>
            <ul class="grid gap-3 sm:grid-cols-3">
                @foreach ($this->guides as $guide)
                    <li>
                        <a href="{{ $guide->url() }}" wire:navigate class="block h-full rounded-2xl bg-white p-4 ring-1 ring-line/60 transition hover:ring-primary/40">
                            <span class="text-xs font-semibold text-primary">{{ $guide->categoryLabel() }}</span>
                            <span class="mt-1 block font-semibold text-navy">{{ $guide->title }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
