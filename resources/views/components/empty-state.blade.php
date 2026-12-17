{{--
    <x-empty-state icon="heart" title="Aucun favori" description="Touchez le cœur d'une annonce pour la retrouver ici.">
        <x-button href="{{ route('home') }}">Voir les annonces</x-button>
    </x-empty-state>
--}}
@props([
    'icon' => 'inbox',
    'title',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center px-6 py-14 text-center']) }}>
    <div class="relative mb-5">
        <span class="absolute inset-0 scale-150 rounded-full bg-primary-light/60 blur-xl" aria-hidden="true"></span>
        <span class="relative flex size-16 items-center justify-center rounded-2xl bg-primary-light text-primary">
            @icon($icon, 'outline', 'size-8')
        </span>
    </div>

    <h3 class="text-lg font-bold text-navy">{{ $title }}</h3>

    @if ($description)
        <p class="mt-1.5 max-w-sm text-sm leading-relaxed text-muted">{{ $description }}</p>
    @endif

    @if ($slot->isNotEmpty())
        <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
            {{ $slot }}
        </div>
    @endif
</div>
