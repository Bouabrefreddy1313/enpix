{{--
    Squelette d'une carte d'annonce.
    <x-skeleton-card :count="6" />
    Avec Livewire : <div wire:loading.grid wire:target="filters" class="grid ..."> <x-skeleton-card :count="6" /> </div>
--}}
@props([
    'count' => 1,
])

@for ($i = 0; $i < $count; $i++)
    <div {{ $attributes->merge(['class' => 'overflow-hidden rounded-2xl bg-card shadow-sm ring-1 ring-line/60']) }} aria-hidden="true">
        <div class="skeleton aspect-[4/3] w-full rounded-none!"></div>
        <div class="space-y-3 p-4">
            <div class="skeleton h-5 w-2/5"></div>
            <div class="skeleton h-4 w-4/5"></div>
            <div class="skeleton h-4 w-3/5"></div>
            <div class="flex gap-2 pt-1">
                <div class="skeleton h-6 w-16 rounded-full"></div>
                <div class="skeleton h-6 w-16 rounded-full"></div>
                <div class="skeleton h-6 w-12 rounded-full"></div>
            </div>
        </div>
    </div>
@endfor
<span class="sr-only">Chargement…</span>
