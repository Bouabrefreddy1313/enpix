{{-- Titre + sous-titre des pages d'authentification --}}
@props([
    'title',
    'subtitle' => null,
])

<div {{ $attributes->merge(['class' => 'space-y-1.5']) }}>
    <h1 class="text-[26px] leading-tight font-extrabold tracking-tight text-navy sm:text-3xl">{{ $title }}</h1>
    @if ($subtitle)
        <p class="text-[15px] leading-relaxed text-muted">{{ $subtitle }}</p>
    @endif
</div>
