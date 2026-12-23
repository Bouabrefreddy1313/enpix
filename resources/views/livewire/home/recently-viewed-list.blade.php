<div x-data x-init="$wire.load($store.recent.ids())">
    @if ($properties->isNotEmpty())
        <section class="mx-auto mt-10 max-w-7xl lg:px-8" aria-labelledby="recent-viewed-title">
            <h2 id="recent-viewed-title" class="mb-3 px-4 text-xl font-bold text-navy lg:px-0">Vus récemment</h2>
            <div class="no-scrollbar flex snap-x gap-3 overflow-x-auto scroll-px-4 px-4 pb-2 lg:px-0">
                @foreach ($properties as $property)
                    <div class="w-64 shrink-0 snap-start sm:w-72" wire:key="seen-{{ $property->id }}">
                        <x-property-card :property="$property" :gallery="false" :favorited="in_array($property->id, $this->favoriteIds)" class="h-full" />
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>
