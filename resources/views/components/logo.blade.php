{{--
    Logo de l'application (public/icons/logo.png).
      <x-logo />           logo complet
      <x-logo compact />   icône seule (petits espaces)
--}}
@props([
    'compact' => false,
])

@if ($compact)
    <img src="/icons/icon-192.png" alt="{{ config('app.name') }}" width="36" height="36" decoding="async"
        {{ $attributes->merge(['class' => 'size-9 shrink-0 rounded-xl']) }}>
@else
    <img src="/icons/logo.png" alt="{{ config('app.name') }}" width="930" height="300" decoding="async"
        {{ $attributes->merge(['class' => 'h-10 w-auto shrink-0']) }}>
@endif
