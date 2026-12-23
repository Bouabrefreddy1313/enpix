{{-- 410 Gone : annonce retirée qui n'a jamais été publiée (les moteurs l'oublient tout de suite). --}}
<x-layouts::app-mobile title="Annonce retirée" :seo-data="app(\App\Services\Seo\SeoService::class)->defaults('Annonce retirée')->noindex()">
    <div class="mx-auto max-w-xl px-4 py-16 text-center">
        <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-primary-light text-primary">@icon('archive-box-x-mark', 'outline', 'size-8')</span>
        <h1 class="mt-5 text-2xl font-bold text-navy">Cette annonce n'existe plus</h1>
        <p class="mt-2 text-muted">Elle a été retirée par son propriétaire. Découvrez les logements disponibles en ce moment.</p>
        <div class="mt-6 flex justify-center">
            <x-button :href="url('/location')" icon="magnifying-glass">Voir les logements à louer</x-button>
        </div>
    </div>
</x-layouts::app-mobile>
