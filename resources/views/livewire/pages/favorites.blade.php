<div class="mx-auto max-w-7xl px-4 pt-4 lg:px-8 lg:pt-8">
    <div class="mb-5">
        <h1 class="text-2xl font-bold text-navy">Mes favoris</h1>
        <p class="text-sm text-muted">Les biens que vous avez enregistrés avec ♥.</p>
    </div>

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
                <div wire:key="fav-{{ $property->id }}" x-reveal="{{ ($loop->index % 4) * 60 }}">
                    <x-property-card :property="$property" :favorited="true" :eager="$loop->index < 2" class="h-full" />
                </div>
            @endforeach
        </div>

        @if ($this->hasMore)
            <div class="mt-6 text-center">
                <x-button variant="outline" wire:click="loadMore" loading="loadMore">Afficher plus</x-button>
            </div>
        @endif
    @endif
</div>
