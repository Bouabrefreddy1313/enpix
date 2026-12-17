{{-- Squelette affiché pendant le chargement différé d'une rangée de cartes (#[Lazy]) --}}
<section class="mx-auto mt-10 max-w-7xl px-4 lg:mt-14 lg:px-8" aria-busy="true" aria-label="Chargement…">
    @if (! empty($title))
        <div class="mb-4 h-7 w-40 skeleton"></div>
    @endif
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-{{ $columns ?? 3 }} lg:gap-6">
        <x-skeleton-card :count="$count ?? 3" />
    </div>
</section>
