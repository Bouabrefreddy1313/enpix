{{--
    Avatar d'un utilisateur : photo (WebP 256 px) ou initiales sur fond coloré.
    <x-avatar :user="$user" class="size-10" />
--}}
@props(['user'])

@php
    $palette = ['bg-primary', 'bg-navy', 'bg-sky-500', 'bg-indigo-500', 'bg-emerald-600', 'bg-amber-500', 'bg-rose-500'];
    $url = $user?->avatar_url;
@endphp

@if ($url)
    <img src="{{ $url }}" alt="{{ $user->name }}" loading="lazy" decoding="async" width="256" height="256"
        {{ $attributes->merge(['class' => 'shrink-0 rounded-full object-cover']) }}>
@else
    <span {{ $attributes->merge(['class' => 'flex shrink-0 items-center justify-center rounded-full font-bold text-white '.$palette[($user?->id ?? 0) % count($palette)]]) }} aria-hidden="true">
        {{ $user?->initials() ?? '?' }}
    </span>
@endif
