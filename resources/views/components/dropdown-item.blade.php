@props([
    'href' => null,
    'icon' => null,
    'danger' => false,
    'active' => false,
    'navigate' => true,
])

@php
    $classes = implode(' ', [
        'flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm font-medium transition-colors',
        $danger ? 'text-danger hover:bg-danger-light' : 'text-navy hover:bg-slate-50',
        $active ? 'bg-primary-light text-primary' : '',
    ]);
@endphp

@if ($href)
    <a href="{{ $href }}" @if ($navigate) wire:navigate @endif role="menuitem" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon) @icon($icon, 'outline', 'size-5 shrink-0 '.($danger ? '' : 'text-muted')) @endif
        <span class="flex-1">{{ $slot }}</span>
    </a>
@else
    <button type="button" role="menuitem" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon) @icon($icon, 'outline', 'size-5 shrink-0 '.($danger ? '' : 'text-muted')) @endif
        <span class="flex-1">{{ $slot }}</span>
        @if ($active) @icon('check', 'mini', 'size-4 text-primary') @endif
    </button>
@endif
