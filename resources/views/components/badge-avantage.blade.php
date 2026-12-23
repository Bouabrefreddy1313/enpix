{{--
    Badges « Avantages EnPix » d'une annonce (2 maximum, lisibles à 360 px).
      <x-badge-avantage :property="$property" />          sur une carte ou une fiche
      <x-badge-avantage type="frais" />                     badge seul (textes marketing)
    N'affiche RIEN pour une annonce sans option (annonces vendeurs).
--}}
@props(['property' => null, 'type' => null, 'size' => 'sm'])

@php
    $types = $property
        ? array_values(array_filter([$property->offre_frais_reduits ? 'frais' : null, $property->offre_visite_reduite ? 'visite' : null]))
        : array_filter([$type]);
    $cls = $size === 'lg' ? 'px-3 py-1.5 text-sm' : 'px-2.5 py-1 text-[11px]';
@endphp

@foreach (array_slice($types, 0, 2) as $t)
    @if ($t === 'frais')
        <span {{ $attributes->merge(['class' => "inline-flex items-center gap-1 rounded-full bg-[#16A34A] $cls leading-none font-bold text-white shadow-sm"]) }}>
            @icon('tag', 'micro', 'size-3.5 shrink-0')Frais d'agence -{{ \App\Support\Offre::reduction() }}&nbsp;%
        </span>
    @elseif ($t === 'visite')
        <span {{ $attributes->merge(['class' => "inline-flex items-center gap-1 rounded-full bg-gradient-to-r from-primary to-sky-500 $cls leading-none font-bold text-white shadow-sm"]) }}>
            @icon('key', 'micro', 'size-3.5 shrink-0')Visite {{ \App\Support\Offre::fcfa(\App\Support\Offre::visitePremiere(), true) }}
        </span>
    @endif
@endforeach
