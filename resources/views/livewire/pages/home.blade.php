@use('App\Enums\PropertyType')
@use('App\Livewire\Pages\Home')

@php
    $searchUrl = route('properties.index');
    $whatsapp = 'https://wa.me/'.config('immo.whatsapp').'?text='.rawurlencode(config('immo.whatsapp_message'));
    $budgets = [
        'location' => [100000 => '100 000 FCFA', 200000 => '200 000 FCFA', 300000 => '300 000 FCFA', 500000 => '500 000 FCFA', 1000000 => '1 000 000 FCFA', 2000000 => '2 000 000 FCFA'],
        'vente' => [15000000 => '15 M FCFA', 30000000 => '30 M FCFA', 50000000 => '50 M FCFA', 100000000 => '100 M FCFA', 200000000 => '200 M FCFA', 500000000 => '500 M FCFA'],
    ];
@endphp

<div>
    {{-- ============================ HERO ============================ --}}
    <section class="relative overflow-hidden bg-gradient-to-b from-primary-light via-[#F0F4FF] to-page">
        <div class="pointer-events-none absolute -top-24 -right-24 size-72 rounded-full bg-primary/10 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute top-40 -left-20 size-56 rounded-full bg-sky-300/20 blur-3xl" aria-hidden="true"></div>

        <div class="relative mx-auto max-w-7xl px-4 pt-8 pb-10 lg:px-8 lg:pt-16 lg:pb-16">
            <div class="max-w-2xl">
                <p class="mb-3 inline-flex items-center gap-2 rounded-full bg-white/80 px-3 py-1 text-xs font-semibold text-primary shadow-sm">
                    <span class="size-1.5 rounded-full bg-success"></span>
                    {{ $this->totalPublished }} biens disponibles à Abidjan
                </p>
                <h1 class="text-3xl leading-tight font-bold tracking-tight text-navy sm:text-4xl lg:text-5xl">
                    Trouvez votre <span class="text-primary">chez-vous</span> à Abidjan, sans vous déplacer.
                </h1>
                <p class="mt-3 text-base text-muted lg:text-lg">Appartements, villas, terrains… vérifiés par notre équipe, avec photos et vidéos.</p>
            </div>

            {{-- Recherche --}}
            <form
                x-data="{
                    transaction: 'location',
                    commune: '',
                    type: '',
                    max: '',
                    budgets: @js($budgets),
                    submit() {
                        const params = new URLSearchParams();
                        params.set('transaction', this.transaction);
                        if (this.commune) params.set('commune', this.commune);
                        if (this.type) params.set('type', this.type);
                        if (this.max) params.set('prix_max', this.max);
                        Livewire.navigate(@js($searchUrl) + '?' + params.toString());
                    },
                }"
                x-on:submit.prevent="submit()"
                class="mt-6 rounded-2xl bg-white p-3 shadow-lg shadow-primary/10 ring-1 ring-line/60 sm:p-4 lg:mt-8 lg:max-w-4xl"
                role="search"
            >
                <div class="mb-3 inline-grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1">
                    <button type="button" x-on:click="transaction = 'location'; max = ''"
                        :class="transaction === 'location' ? 'bg-white text-primary shadow-sm' : 'text-muted'"
                        :aria-pressed="(transaction === 'location').toString()"
                        class="press rounded-lg px-5 py-2 text-sm font-semibold transition">Louer</button>
                    <button type="button" x-on:click="transaction = 'vente'; max = ''"
                        :class="transaction === 'vente' ? 'bg-white text-primary shadow-sm' : 'text-muted'"
                        :aria-pressed="(transaction === 'vente').toString()"
                        class="press rounded-lg px-5 py-2 text-sm font-semibold transition">Acheter</button>
                </div>

                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_auto]">
                    <label class="relative block">
                        <span class="sr-only">Commune</span>
                        @icon('map-pin', 'outline', 'pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-slate-400')
                        <select x-model="commune" class="form-select h-12 w-full rounded-xl border-line bg-white pl-11 text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                            <option value="">Toutes les communes</option>
                            @foreach (config('immo.communes') as $commune)
                                <option value="{{ $commune }}">{{ $commune }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="relative block">
                        <span class="sr-only">Type de bien</span>
                        @icon('home-modern', 'outline', 'pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-slate-400')
                        <select x-model="type" class="form-select h-12 w-full rounded-xl border-line bg-white pl-11 text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                            <option value="">Tous les types</option>
                            @foreach (PropertyType::options() as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="relative block">
                        <span class="sr-only">Budget maximum</span>
                        @icon('banknotes', 'outline', 'pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-slate-400')
                        <select x-model="max" class="form-select h-12 w-full rounded-xl border-line bg-white pl-11 text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                            <option value="">Budget max</option>
                            <template x-for="(label, value) in budgets[transaction]" :key="transaction + value">
                                <option :value="value" x-text="label + (transaction === 'location' ? ' / mois' : '')"></option>
                            </template>
                        </select>
                    </label>

                    <x-button type="submit" size="lg" icon="magnifying-glass" class="h-12 w-full lg:w-auto">Rechercher</x-button>
                </div>
            </form>
        </div>
    </section>

    {{-- ============================ CATÉGORIES ============================ --}}
    <section class="mx-auto max-w-7xl lg:px-8" aria-label="Catégories">
        <div class="no-scrollbar flex snap-x gap-2 overflow-x-auto scroll-px-4 px-4 py-1 lg:flex-wrap lg:px-0">
            @foreach (Home::CATEGORIES as $type => [$label, $icon])
                <a href="{{ $searchUrl }}?type={{ $type }}" wire:navigate
                    class="press flex shrink-0 snap-start items-center gap-2 rounded-full bg-white py-2 pr-4 pl-2 text-sm font-semibold text-navy shadow-sm ring-1 ring-line/70 transition hover:text-primary hover:ring-primary/40">
                    <span class="flex size-8 items-center justify-center rounded-full bg-primary-light text-primary">
                        @icon($icon, 'outline', 'size-4.5')
                    </span>
                    {{ $label }}
                    @if ($count = $this->categoryCounts[$type] ?? 0)
                        <span class="text-xs font-medium text-muted">{{ $count }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    </section>

    {{-- À la une : chargé après l'affichage de la page (composant différé) --}}
    @livewire(\App\Livewire\Home\FeaturedCarousel::class, ['lazy' => true])

    {{-- ============================ RÉCENTES ============================ --}}
    <section class="mx-auto mt-6 max-w-7xl px-4 lg:mt-10 lg:px-8" aria-labelledby="recent-title">
        <div class="mb-4 flex items-end justify-between gap-4">
            <div>
                <p class="text-xs font-semibold tracking-wider text-primary uppercase">Nouveautés</p>
                <h2 id="recent-title" class="text-xl font-bold text-navy lg:text-2xl">Annonces récentes</h2>
            </div>
            <a href="{{ $searchUrl }}" wire:navigate class="inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">
                Tout voir @icon('arrow-right', 'micro', 'size-4')
            </a>
        </div>

        @if ($this->recent->isEmpty())
            <div class="rounded-2xl bg-card shadow-sm">
                <x-empty-state icon="home-modern" title="Aucune annonce pour le moment" description="Revenez bientôt : de nouveaux biens sont publiés chaque semaine." />
            </div>
        @else
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 lg:gap-6">
                @foreach ($this->recent as $property)
                    <div x-reveal="{{ ($loop->index % 4) * 70 }}" wire:key="recent-{{ $property->id }}">
                        <x-property-card :property="$property" :favorited="in_array($property->id, $this->favoriteIds)" class="h-full" />
                    </div>
                @endforeach
            </div>

            <div class="mt-6 text-center">
                <x-button variant="outline" :href="$searchUrl" icon-right="arrow-right">Voir toutes les annonces</x-button>
            </div>
        @endif
    </section>

    {{-- Par commune : chargé quand la section approche de l'écran --}}
    @livewire(\App\Livewire\Home\CommuneGrid::class, ['lazy' => true])

    {{-- ============================ CTA ============================ --}}
    <section class="mx-auto mt-12 max-w-7xl px-4 lg:mt-16 lg:px-8">
        <div class="relative overflow-hidden rounded-3xl bg-navy px-6 py-8 text-white lg:flex lg:items-center lg:justify-between lg:px-12 lg:py-12">
            <div class="pointer-events-none absolute -right-16 -bottom-16 size-64 rounded-full bg-primary/40 blur-3xl" aria-hidden="true"></div>
            <div class="relative max-w-xl">
                <h2 class="text-2xl font-bold">Vous ne trouvez pas ?</h2>
                <p class="mt-2 text-white/75">Dites-nous ce que vous cherchez (commune, budget, nombre de pièces) : nous vous envoyons les biens correspondants, même avant leur publication.</p>
            </div>
            <a href="{{ $whatsapp }}" target="_blank" rel="noopener"
                class="press relative mt-6 inline-flex h-12 items-center gap-2 rounded-xl bg-[#25D366] px-6 font-semibold text-white shadow-lg transition hover:brightness-105 lg:mt-0">
                <svg class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.39-1.48-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.5h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.21 3.08.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.22 1.36.19 1.87.12.57-.09 1.76-.72 2.01-1.42.25-.7.25-1.29.17-1.42-.07-.13-.27-.2-.57-.35M12.05 21.8h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.9-9.88 2.64 0 5.12 1.03 6.99 2.9a9.82 9.82 0 0 1 2.9 6.99c-.01 5.45-4.44 9.88-9.9 9.88m8.41-18.3A11.82 11.82 0 0 0 12.05 0C5.5 0 .16 5.34.16 11.89c0 2.1.55 4.14 1.59 5.94L.06 24l6.3-1.65a11.88 11.88 0 0 0 5.68 1.45h.01c6.55 0 11.89-5.34 11.89-11.89 0-3.18-1.24-6.16-3.48-8.41"/></svg>
                Écrivez-nous sur WhatsApp
            </a>
        </div>
    </section>

    {{-- ============================ WHATSAPP FLOTTANT ============================ --}}
    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" aria-label="Nous contacter sur WhatsApp"
        class="press fixed right-4 bottom-fab z-40 flex size-14 items-center justify-center rounded-full bg-[#25D366] text-white shadow-lg shadow-black/20 transition hover:scale-105 lg:right-8 lg:bottom-8">
        <span class="absolute inset-0 animate-ping rounded-full bg-[#25D366] opacity-30 motion-reduce:hidden" aria-hidden="true"></span>
        <svg class="relative size-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.39-1.48-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.5h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.21 3.08.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.22 1.36.19 1.87.12.57-.09 1.76-.72 2.01-1.42.25-.7.25-1.29.17-1.42-.07-.13-.27-.2-.57-.35M12.05 21.8h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.9-9.88 2.64 0 5.12 1.03 6.99 2.9a9.82 9.82 0 0 1 2.9 6.99c-.01 5.45-4.44 9.88-9.9 9.88m8.41-18.3A11.82 11.82 0 0 0 12.05 0C5.5 0 .16 5.34.16 11.89c0 2.1.55 4.14 1.59 5.94L.06 24l6.3-1.65a11.88 11.88 0 0 0 5.68 1.45h.01c6.55 0 11.89-5.34 11.89-11.89 0-3.18-1.24-6.16-3.48-8.41"/></svg>
    </a>
</div>
