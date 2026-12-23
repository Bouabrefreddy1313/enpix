{{--
    Comparatif « Ailleurs en général » / « Chez EnPix » pour un loyer et un nombre de visites (paramètres).
      <x-comparatif :loyer="100000" :visites="3" />
--}}
@props(['loyer' => 100000, 'visites' => 3])

@php
    $o = \App\Support\Offre::class;
    $F = fn ($v) => $o::fcfa($v, true);
    $dep = $o::cautionDefaut();
    $adv = $o::avanceDefaut();
    $base = $loyer * ($dep + $adv);
    $rows = [
        ['Caution ('.$dep.' mois) + avance ('.$adv.' mois)', $base, $base],
        ['Frais d\'agence', $o::fraisAgenceMarche($loyer), $o::fraisAgence($loyer)],
        ['Visites ('.$visites.' maison'.($visites > 1 ? 's' : '').')', $o::visitesMarche($visites), $o::visites($visites)],
    ];
    $tAilleurs = array_sum(array_column($rows, 1));
    $tEnpix = array_sum(array_column($rows, 2));
@endphp

<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-2xl bg-card shadow-sm ring-1 ring-line/60']) }}>
    <table class="w-full text-sm">
        <caption class="px-4 pt-4 pb-2 text-left text-sm text-muted">Exemple pour un loyer de <strong class="text-navy">{{ $o::fcfa($loyer) }}</strong> par mois</caption>
        <thead>
            <tr class="text-xs tracking-wide uppercase">
                <th scope="col" class="px-4 py-2 text-left font-semibold text-muted"><span class="sr-only">Poste</span></th>
                <th scope="col" class="bg-slate-100 px-3 py-2 text-right font-semibold text-slate-500">Ailleurs en général</th>
                <th scope="col" class="bg-primary px-3 py-2 text-right font-semibold text-white">Chez EnPix</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-line">
            @foreach ($rows as [$label, $ailleurs, $enpix])
                <tr>
                    <th scope="row" class="px-4 py-2.5 text-left font-normal text-navy">{{ $label }}</th>
                    <td class="bg-slate-50 px-3 py-2.5 text-right whitespace-nowrap text-slate-500 tabular-nums">{{ $F($ailleurs) }}</td>
                    <td class="bg-primary-light px-3 py-2.5 text-right font-semibold whitespace-nowrap text-primary tabular-nums">{{ $F($enpix) }}</td>
                </tr>
            @endforeach
            <tr class="font-bold">
                <th scope="row" class="px-4 py-3 text-left text-navy">Total</th>
                <td class="bg-slate-100 px-3 py-3 text-right whitespace-nowrap text-slate-600 tabular-nums">{{ $F($tAilleurs) }}</td>
                <td class="bg-primary px-3 py-3 text-right whitespace-nowrap text-white tabular-nums">{{ $F($tEnpix) }}</td>
            </tr>
        </tbody>
    </table>
    <p class="flex flex-wrap items-center justify-between gap-2 bg-[#16A34A]/10 px-4 py-3 text-sm">
        <span class="font-bold text-[#15803D]">Économie : {{ $o::fcfa($tAilleurs - $tEnpix) }}</span>
        <span class="text-xs text-muted">Sur les logements gérés par EnPix. « Ailleurs » : pratiques habituelles à Abidjan.</span>
    </p>
</div>
