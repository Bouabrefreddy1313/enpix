{{--
    « Combien faut-il pour entrer ? » — tableau du coût d'entrée d'une annonce.
    Avec l'offre EnPix : frais d'agence barrés, badge, total comparé et économie.
    Sans l'offre (annonces vendeurs) : calcul classique, aucune comparaison.
      <x-cout-entree :property="$p" />
--}}
@props(['property'])

@php
    $c = $property->entryCost();
    $F = fn ($v) => \App\Support\Offre::fcfa($v, true);
@endphp

@if ($c['total'])
    <section {{ $attributes->merge(['class' => 'overflow-hidden rounded-2xl bg-card shadow-sm ring-1 '.($c['reduced'] ? 'ring-primary/30' : 'ring-line/60')]) }} aria-labelledby="entry-title">
        <div class="flex items-center justify-between gap-3 px-4 pt-4 lg:px-5">
            <h2 id="entry-title" class="font-bold text-navy">Combien faut-il pour entrer ?</h2>
            @if ($c['reduced'])
                <x-badge-avantage type="frais" />
            @endif
        </div>

        <table class="mt-3 w-full text-sm">
            <caption class="sr-only">Détail du coût d'entrée</caption>
            <tbody class="divide-y divide-line">
                @foreach ($c['lines'] as $line)
                    <tr>
                        <th scope="row" class="px-4 py-2.5 text-left font-normal text-muted lg:px-5">{{ $line['label'] }}</th>
                        <td class="px-4 py-2.5 text-right font-semibold whitespace-nowrap text-navy tabular-nums lg:px-5">
                            @isset($line['market'])
                                <del class="mr-1.5 font-normal text-slate-400" aria-label="au lieu de {{ $F($line['market']) }}">{{ $F($line['market']) }}</del>
                            @endisset
                            {{ $F($line['amount']) }}
                        </td>
                    </tr>
                @endforeach
                <tr class="bg-page">
                    <th scope="row" class="px-4 py-3 text-left font-bold text-navy lg:px-5">Total pour entrer</th>
                    <td class="px-4 py-3 text-right font-extrabold whitespace-nowrap text-navy tabular-nums lg:px-5">
                        {{ $F($c['total']) }}
                        @if ($c['reduced'] && $c['market_total'])
                            <span class="block text-xs font-normal text-muted">au lieu de {{ $F($c['market_total']) }} en général ailleurs</span>
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>

        @if ($c['reduced'] && $c['savings'])
            <p class="flex items-center gap-2 bg-[#16A34A] px-4 py-3 text-sm font-bold text-white lg:px-5">
                @icon('check-badge', 'solid', 'size-5 shrink-0')
                Vous économisez {{ \App\Support\Offre::fcfa($c['savings']) }} avec EnPix
            </p>
        @endif

        <p class="px-4 py-3 text-xs text-muted lg:px-5">
            @if ($c['reduced'])
                Frais d'agence : {{ \App\Support\Offre::pourcentageTexte() }} d'un mois de loyer, sur les logements gérés par EnPix.
                <a href="{{ route('advantages') }}" wire:navigate class="font-semibold text-primary hover:underline">Comment ça marche ?</a>
            @else
                Montants indiqués par le propriétaire, à confirmer lors de la visite. Ne versez rien avant d'avoir visité.
            @endif
        </p>
    </section>
@endif
