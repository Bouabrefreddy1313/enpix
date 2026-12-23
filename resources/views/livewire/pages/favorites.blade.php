<div class="mx-auto max-w-7xl px-4 pt-4 lg:px-8 lg:pt-8"
    x-data="{
        compare: false,
        picked: [],
        toggle(id) {
            if (this.picked.includes(id)) this.picked = this.picked.filter(x => x !== id);
            else if (this.picked.length < 3) this.picked.push(id);
            else window.toast('3 logements maximum à comparer.', 'info');
        },
        go() { Livewire.navigate(@js(route('favorites.compare')) + '?ids=' + this.picked.join(',')) },
    }">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-navy">Mes favoris</h1>
            <p class="text-sm text-muted">Les logements que vous avez enregistrés avec ♥.</p>
        </div>
        @if ($this->properties->count() >= 2)
            <x-button variant="outline" size="sm" icon="scale" x-on:click="compare = ! compare; picked = []">
                <span x-text="compare ? 'Annuler' : 'Comparer'">Comparer</span>
            </x-button>
        @endif
    </div>

    <p x-show="compare" x-cloak class="mb-4 rounded-xl bg-primary-light px-4 py-3 text-sm text-primary">Choisissez 2 ou 3 logements à comparer.</p>

    @if ($this->properties->isEmpty())
        <div class="rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
            <x-empty-state icon="heart" title="Aucun favori pour le moment"
                description="Touchez le cœur d'une annonce pour la retrouver ici, même sans réseau.">
                <x-button :href="route('properties.index')" icon="magnifying-glass">Parcourir les annonces</x-button>
            </x-empty-state>
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 lg:gap-6 xl:grid-cols-4">
            @foreach ($this->properties as $property)
                <div wire:key="fav-{{ $property->id }}" x-reveal="{{ ($loop->index % 4) * 60 }}" class="relative">
                    <x-property-card :property="$property" :favorited="true" :eager="$loop->index < 2" class="h-full" />
                    {{-- Mode comparaison : la carte devient une case à cocher --}}
                    <button type="button" x-show="compare" x-cloak x-on:click="toggle({{ $property->id }})"
                        :aria-pressed="picked.includes({{ $property->id }}).toString()" aria-label="Comparer : {{ $property->title }}"
                        :class="picked.includes({{ $property->id }}) ? 'ring-4 ring-primary bg-primary/10' : 'bg-white/40'"
                        class="absolute inset-0 z-20 flex items-start justify-end rounded-2xl p-3 backdrop-blur-[1px] transition">
                        <span class="flex size-8 items-center justify-center rounded-full border-2 border-white bg-white shadow"
                            :class="picked.includes({{ $property->id }}) ? 'bg-primary! text-white' : 'text-transparent'">@icon('check', 'mini', 'size-5')</span>
                    </button>
                </div>
            @endforeach
        </div>

        @if ($this->hasMore)
            <div class="mt-6 text-center">
                <x-button variant="outline" wire:click="loadMore" loading="loadMore">Afficher plus</x-button>
            </div>
        @endif

        {{-- Barre d'action de la comparaison --}}
        <div x-show="compare" x-cloak x-transition class="fixed inset-x-0 bottom-[calc(5rem+env(safe-area-inset-bottom))] z-40 px-4 lg:bottom-6">
            <div class="mx-auto flex max-w-md items-center justify-between gap-3 rounded-2xl bg-navy px-4 py-3 text-white shadow-lg">
                <span class="text-sm"><span class="font-bold" x-text="picked.length"></span> / 3 sélectionné(s)</span>
                <button type="button" x-on:click="go()" :disabled="picked.length < 2"
                    class="press rounded-xl bg-primary px-4 py-2 text-sm font-bold disabled:opacity-40">Comparer</button>
            </div>
        </div>
    @endif
</div>
