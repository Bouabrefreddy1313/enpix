@php $o = \App\Support\Offre::class; @endphp

<div class="mx-auto max-w-5xl px-4 pt-4 lg:px-8 lg:pt-8">
    <x-seo.breadcrumbs :items="[['name' => 'Accueil', 'url' => url('/')], ['name' => 'Nos avantages', 'url' => route('advantages')]]" class="mb-2" />

    <header class="rounded-3xl bg-gradient-to-br from-navy to-primary px-5 py-8 text-white sm:px-8 lg:py-12">
        <h1 class="text-2xl leading-tight font-bold sm:text-3xl lg:text-4xl">Frais d'agence à {{ $o::pourcentageTexte() }} et visites dès {{ $o::fcfa($o::visitePremiere(), true) }}</h1>
        <p class="mt-3 max-w-2xl text-white/85">
            En général à Abidjan, il faut payer {{ $o::cautionDefaut() }} mois de caution, {{ $o::avanceDefaut() }} mois d'avance et {{ $o::moisMarcheTexte() }} de frais d'agence,
            et chaque visite coûte habituellement {{ $o::fcfa($o::visiteMarche()) }}. Chez EnPix, les frais d'agence sont de {{ $o::pourcentageTexte() }} d'un mois de loyer,
            et la visite coûte {{ $o::fcfa($o::visitePremiere()) }} pour la première maison, puis {{ $o::fcfa($o::visiteSuivante()) }} par maison suivante.
        </p>
        <p class="mt-3 text-sm text-white/70">Avantages valables sur les logements gérés par EnPix (mention « Géré par EnPix »).</p>
        <x-button :href="url('/location?avantages=1')" class="mt-5" icon-right="arrow-right">Voir les logements EnPix</x-button>
    </header>

    {{-- Exemples chiffrés à plusieurs budgets --}}
    <section class="mt-10" aria-labelledby="examples-title">
        <h2 id="examples-title" class="mb-4 text-xl font-bold text-navy">Ce que vous économisez sur les frais d'agence</h2>
        <div class="overflow-x-auto rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
            <table class="w-full text-sm">
                <thead class="bg-page text-xs tracking-wide text-muted uppercase">
                    <tr><th scope="col" class="px-4 py-3 text-left">Loyer mensuel</th><th scope="col" class="px-4 py-3 text-right">Ailleurs en général</th><th scope="col" class="px-4 py-3 text-right">Chez EnPix</th><th scope="col" class="px-4 py-3 text-right">Économie</th></tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ([50000, 100000, 200000, 500000] as $loyer)
                        <tr>
                            <th scope="row" class="px-4 py-3 text-left font-semibold text-navy">{{ $o::fcfa($loyer) }}</th>
                            <td class="px-4 py-3 text-right text-slate-500 tabular-nums">{{ $o::fcfa($o::fraisAgenceMarche($loyer), true) }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-primary tabular-nums">{{ $o::fcfa($o::fraisAgence($loyer), true) }}</td>
                            <td class="px-4 py-3 text-right font-bold text-[#16A34A] tabular-nums">{{ $o::fcfa($o::fraisAgenceMarche($loyer) - $o::fraisAgence($loyer), true) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="mt-10 grid gap-6 lg:grid-cols-2" aria-labelledby="compare-title">
        <div>
            <h2 id="compare-title" class="mb-4 text-xl font-bold text-navy">Ailleurs ou chez EnPix : l'exemple complet</h2>
            <x-comparatif :loyer="100000" :visites="3" />
        </div>
        <div>
            <h2 class="mb-4 text-xl font-bold text-navy">Comment ça marche</h2>
            <ol class="space-y-3">
                @foreach ([
                    ['magnifying-glass', 'Je choisis', 'Je repère les logements « Géré par EnPix » avec le filtre Avantages EnPix.'],
                    ['key', 'Je visite', 'Je programme la visite depuis l\'annonce : '.$o::fcfa($o::visitePremiere(), true).' la première, puis '.$o::fcfa($o::visiteSuivante(), true).' par logement suivant.'],
                    ['check-badge', 'Je valide', 'Le coût d\'entrée est détaillé à l\'avance : caution, avance et frais d\'agence à '.$o::pourcentageTexte().'.'],
                    ['home-modern', 'J\'emménage', 'Je signe le bail, je règle l\'entrée et je reçois les clés.'],
                ] as $i => [$icon, $title, $text])
                    <li class="flex gap-3 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary text-white">@icon($icon, 'outline', 'size-5')</span>
                        <span><span class="block font-bold text-navy">{{ $i + 1 }}. {{ $title }}</span><span class="text-sm text-muted">{{ $text }}</span></span>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <x-calculateur-economie class="mt-10" />

    <section class="mt-10" aria-labelledby="faq-title">
        <h2 id="faq-title" class="mb-4 text-xl font-bold text-navy">Questions fréquentes</h2>
        <div class="divide-y divide-line rounded-2xl bg-white ring-1 ring-line/60">
            @foreach ($faq as $item)
                <details class="group px-5 py-4" @if ($loop->first) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold text-navy">{{ $item['q'] }} @icon('chevron-down', 'mini', 'size-5 shrink-0 text-muted transition group-open:rotate-180')</summary>
                    <p class="mt-2 text-sm leading-relaxed text-muted">{{ $item['a'] }}</p>
                </details>
            @endforeach
        </div>
    </section>

    <div class="mt-10 rounded-3xl bg-primary-light p-6 text-center">
        <p class="text-lg font-bold text-navy">Prêt à louer sans vous ruiner ?</p>
        <x-button :href="url('/location?avantages=1')" class="mt-3" icon-right="arrow-right">Voir les logements EnPix</x-button>
    </div>
</div>
