{{--
    Logo blanc des pages d'authentification (posé sur la photo) : icône + nom en blanc.
    Icône : public/images/icone.svg si présent, sinon l'icône PWA (public/icons/icon-192.png).
--}}
@php
    $icon = is_file(public_path('images/icone.svg')) ? '/images/icone.svg' : '/icons/icon-192.png';
@endphp

<a href="{{ route('home') }}" wire:navigate {{ $attributes->merge(['class' => 'press inline-flex items-center gap-2.5 rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white']) }}
    aria-label="{{ config('app.name') }} — accueil">
    <img src="{{ $icon }}" alt="" width="40" height="40" decoding="async" class="size-10 rounded-xl shadow-lg shadow-navy/30">
    <span class="text-2xl font-extrabold tracking-tight text-white">{{ config('app.name') }}</span>
</a>
