@use('App\Enums\PropertyFeature')
@use('App\Enums\PropertyType')
@use('App\Enums\TransactionType')
@use('App\Livewire\Pages\Search')

@php
    $properties = $this->properties;
    $total = $this->total;
    $active = $this->activeFilters;
    $filterTargets = 'q,transaction,type,commune,minPrice,maxPrice,bedrooms,furnished,features,sort,resetFilters,removeFilter';

    $heading = 'Biens '.match ($transaction) { 'location' => 'à louer', 'vente' => 'à vendre', default => 'à louer et à vendre' }
        .($commune !== '' && in_array($commune, config('immo.communes'), true) ? ' à '.$commune : ' à Abidjan');

    $chip = 'press inline-flex cursor-pointer items-center justify-center rounded-full border px-3.5 py-2 text-sm font-semibold transition-colors';
    $chipOn = 'peer-checked:border-primary peer-checked:bg-primary peer-checked:text-white';
    $chipOff = 'border-line bg-white text-navy hover:border-primary/40';
@endphp

<div
    x-data="{ sheet: false }"
    x-effect="document.documentElement.classList.toggle('overflow-hidden', sheet)"
    x-on:keydown.escape.window="sheet = false"
    x-on:livewire:navigating.window="document.documentElement.classList.remove('overflow-hidden')"
    class="mx-auto max-w-7xl px-4 pt-4 lg:px-8 lg:pt-8"
>
    {{-- ======================= En-tête + barre d'outils ======================= --}}
    <div class="mb-4 lg:mb-6">
        <h1 class="text-xl font-bold text-navy lg:text-3xl">{{ $heading }}</h1>
    </div>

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
                {{-- Transaction --}}
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-navy">Transaction</legend>
                    <div class="grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1">
                        @foreach (['' => 'Tout', ...TransactionType::options()] as $value => $label)
                            <label class="cursor-pointer">
                                <input type="radio" wire:model.live="transaction" value="{{ $value }}" class="peer sr-only">
                                <span class="block rounded-lg py-2 text-center text-sm font-semibold text-muted transition peer-checked:bg-white peer-checked:text-primary peer-checked:shadow-sm peer-focus-visible:ring-2 peer-focus-visible:ring-primary/30">
                                    {{ $value === '' ? $label : ($value === 'location' ? 'Louer' : 'Acheter') }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                {{-- Type --}}
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-navy">Type de bien</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (['' => 'Tous', ...PropertyType::options()] as $value => $label)
                            <label>
                                <input type="radio" wire:model.live="type" value="{{ $value }}" class="peer sr-only">
                                <span class="{{ $chip }} {{ $chipOff }} {{ $chipOn }} peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                {{-- Commune --}}
                <div>
                    <label for="filter-commune" class="mb-2 block text-sm font-semibold text-navy">Commune</label>
                    <select id="filter-commune" wire:model.live="commune" class="form-select h-11 w-full rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                        <option value="">Toutes les communes</option>
                        @foreach (config('immo.communes') as $c)
                            <option value="{{ $c }}">{{ $c }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Prix --}}
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-navy">Prix (FCFA)</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <label>
                            <span class="sr-only">Prix minimum</span>
                            <input type="text" inputmode="numeric" wire:model.live.debounce.600ms="minPrice" placeholder="Min"
                                x-on:input="$event.target.value = $event.target.value.replace(/\D/g, '')"
                                class="form-input h-11 w-full rounded-xl border-line text-base text-navy tabular-nums placeholder:text-slate-400 focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                        </label>
                        <label>
                            <span class="sr-only">Prix maximum</span>
                            <input type="text" inputmode="numeric" wire:model.live.debounce.600ms="maxPrice" placeholder="Max"
                                x-on:input="$event.target.value = $event.target.value.replace(/\D/g, '')"
                                class="form-input h-11 w-full rounded-xl border-line text-base text-navy tabular-nums placeholder:text-slate-400 focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                        </label>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @foreach (($transaction === 'vente' ? [25000000 => '25 M', 50000000 => '50 M', 100000000 => '100 M'] : [150000 => '150 000', 300000 => '300 000', 500000 => '500 000']) as $value => $label)
                            <button type="button" wire:click="$set('maxPrice', '{{ $value }}')"
                                class="press rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-muted hover:bg-primary-light hover:text-primary">≤ {{ $label }}</button>
                        @endforeach
                    </div>
                </fieldset>

                {{-- Chambres --}}
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-navy">Chambres</legend>
                    <div class="grid grid-cols-5 gap-1.5">
                        @foreach (['' => 'Tout', '1' => '1', '2' => '2', '3' => '3', '4' => '4+'] as $value => $label)
                            <label>
                                <input type="radio" wire:model.live="bedrooms" value="{{ $value }}" class="peer sr-only">
                                <span class="{{ $chip }} {{ $chipOff }} {{ $chipOn }} w-full px-0 peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                {{-- Meublé --}}
                <label class="flex cursor-pointer items-center justify-between gap-3">
                    <span class="text-sm font-semibold text-navy">Meublé uniquement</span>
                    <input type="checkbox" wire:model.live="furnished" class="peer sr-only">
                    <span class="relative h-7 w-12 shrink-0 rounded-full bg-slate-200 transition-colors after:absolute after:top-0.5 after:left-0.5 after:size-6 after:rounded-full after:bg-white after:shadow-sm after:transition-transform peer-checked:bg-primary peer-checked:after:translate-x-5 peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20"></span>
                </label>

                {{-- Équipements --}}
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-navy">Équipements</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (PropertyFeature::cases() as $feature)
                            <label>
                                <input type="checkbox" wire:model.live="features" value="{{ $feature->value }}" class="peer sr-only">
                                <span class="{{ $chip }} {{ $chipOff }} gap-1.5 py-1.5 peer-checked:border-primary peer-checked:bg-primary-light peer-checked:text-primary peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20">
                                    @icon($feature->icon(), 'mini', 'size-4')
                                    {{ $feature->label() }}
                                </span>
                            </label>
                        @endforeach
                    </div>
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
                        Voir {{ $total }} {{ $total > 1 ? 'résultats' : 'résultat' }}
                    </span>
                    <span wire:loading wire:target="{{ $filterTargets }}">Recherche…</span>
                </x-button>
            </div>
        </aside>

        {{-- ======================= Résultats ======================= --}}
        <section aria-live="polite" aria-busy="false" wire:loading.attr="aria-busy" wire:target="{{ $filterTargets }}">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <p class="mr-2 text-sm text-muted">
                    <span class="font-bold text-navy">{{ number_format($total, 0, ',', ' ') }}</span>
                    {{ $total > 1 ? 'biens trouvés' : 'bien trouvé' }}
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
                    <h2 class="text-lg font-bold text-navy">Aucun bien ne correspond</h2>
                    <p class="mx-auto mt-1.5 max-w-sm text-sm leading-relaxed text-muted">
                        Essayez d'élargir votre recherche (autre commune, budget plus large) ou dites-nous ce que vous cherchez.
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
                        <div wire:key="result-{{ $property->id }}" x-reveal="{{ ($loop->index % 3) * 60 }}">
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
                    <div wire:key="sentinel-{{ $perPage }}" x-intersect.margin.400px="$wire.loadMore()" class="h-px" aria-hidden="true"></div>
                    <div class="mt-6 text-center" wire:loading.remove wire:target="loadMore">
                        <x-button variant="ghost" wire:click="loadMore">Afficher plus d'annonces</x-button>
                    </div>
                @elseif ($total > Search::PAGE_SIZE)
                    <p class="mt-8 text-center text-sm text-muted">Vous avez vu les {{ $total }} annonces 🎉</p>
                @endif
            @endif
        </section>
    </div>
</div>
