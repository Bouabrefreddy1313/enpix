{{--
    <x-button>Envoyer</x-button>
    <x-button variant="outline" href="{{ route('home') }}" icon="arrow-left">Retour</x-button>
    <x-button type="submit" loading="save" block>Enregistrer</x-button>   (spinner pendant wire:target="save")
    Variantes : primary | outline | ghost | danger — Tailles : sm | md | lg
--}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
    'navigate' => true,
    'icon' => null,
    'iconRight' => null,
    'loading' => null,
    'block' => false,
])

@php
    $variants = [
        'primary' => 'bg-primary text-white shadow-sm hover:bg-primary-hover hover:shadow-lg hover:shadow-primary/20 focus-visible:ring-primary/40',
        'outline' => 'border border-line bg-white text-navy hover:border-primary hover:text-primary focus-visible:ring-primary/30',
        'ghost' => 'bg-transparent text-navy hover:bg-primary-light hover:text-primary focus-visible:ring-primary/30',
        'danger' => 'bg-danger text-white shadow-sm hover:bg-red-700 hover:shadow-lg hover:shadow-danger/20 focus-visible:ring-danger/40',
    ];

    $sizes = [
        'sm' => 'h-9 px-3.5 text-sm gap-1.5',
        'md' => 'h-11 px-5 text-sm gap-2',
        'lg' => 'h-13 px-6 text-base gap-2',
    ];

    $iconSizes = ['sm' => 'size-4', 'md' => 'size-5', 'lg' => 'size-5'];

    $classes = implode(' ', [
        'press inline-flex shrink-0 items-center justify-center rounded-xl font-semibold whitespace-nowrap select-none',
        'focus:outline-none focus-visible:ring-4 disabled:cursor-not-allowed disabled:opacity-60',
        $variants[$variant] ?? $variants['primary'],
        $sizes[$size] ?? $sizes['md'],
        $block ? 'w-full' : '',
    ]);

    $iconClass = $iconSizes[$size] ?? 'size-5';
    $isInternal = $href && (str_starts_with($href, url('/')) || str_starts_with($href, '/'));
@endphp

@if ($href)
    <a href="{{ $href }}" @if ($navigate && $isInternal) wire:navigate @endif {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon) @icon($icon, 'outline', ($iconClass)) @endif
        {{ $slot }}
        @if ($iconRight) @icon($iconRight, 'outline', ($iconClass)) @endif
    </a>
@else
    <button
        type="{{ $type }}"
        @if ($loading) wire:loading.attr="disabled" wire:target="{{ $loading }}" @endif
        {{ $attributes->merge(['class' => $classes]) }}
    >
        @if ($loading)
            <svg wire:loading wire:target="{{ $loading }}" class="{{ $iconClass }} animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/>
                <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
            </svg>
        @endif

        @if ($icon)
            <span @if ($loading) wire:loading.remove wire:target="{{ $loading }}" @endif class="inline-flex">
                @icon($icon, 'outline', ($iconClass))
            </span>
        @endif

        {{ $slot }}

        @if ($iconRight) @icon($iconRight, 'outline', ($iconClass)) @endif
    </button>
@endif
