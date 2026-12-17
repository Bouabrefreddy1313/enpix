{{--
    <x-badge>Nouveau</x-badge>
    <x-badge variant="success" dot>Disponible</x-badge>
    Variantes : primary | success | warning | danger | neutral | solid
--}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'dot' => false,
])

@php
    $variants = [
        'primary' => 'bg-primary-light text-primary',
        'success' => 'bg-success-light text-success',
        'warning' => 'bg-warning-light text-amber-700',
        'danger' => 'bg-danger-light text-danger',
        'neutral' => 'bg-slate-100 text-muted',
        'solid' => 'bg-primary text-white',
    ];

    $sizes = [
        'sm' => 'px-2 py-0.5 text-[11px]',
        'md' => 'px-2.5 py-1 text-xs',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full font-semibold leading-none '.($variants[$variant] ?? $variants['primary']).' '.($sizes[$size] ?? $sizes['md'])]) }}>
    @if ($dot)
        <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
    @endif
    {{ $slot }}
</span>
