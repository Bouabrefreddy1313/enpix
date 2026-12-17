@php
    $series = $stats->visitsSeries();
    $sources = $stats->sources();
    $devices = $stats->devices();
    $hours = $stats->peakHours();
    $top = $stats->topProperties();
    $communes = $stats->topCommunes();
    $types = $stats->topTypes();
    $key = $stats->from->timestamp.'-'.$stats->to->timestamp;
    $n = fn ($v) => number_format((float) $v, 0, ',', ' ');
    $card = 'rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-5';
@endphp
<div class="space-y-6">
        {{-- ======================= Visites + sources ======================= --}}
        <div class="grid gap-4 xl:grid-cols-3 xl:gap-6">
            <section class="{{ $card }} xl:col-span-2" aria-labelledby="chart-visits">
                <h2 id="chart-visits" class="font-bold text-navy">Visites</h2>
                <p class="text-xs text-muted">{{ ['hour' => 'Par heure', 'day' => 'Par jour', 'month' => 'Par mois'][$stats->granularity()] }}</p>
                <div class="mt-3 h-72" wire:key="visits-{{ $key }}"
                    x-data="chart(@js(['type' => 'line', 'labels' => $series['labels'], 'datasets' => [
                        ['label' => 'Visiteurs uniques', 'data' => $series['visitors']],
                        ['label' => 'Pages vues', 'data' => $series['views']],
                    ]]))">
                    <canvas x-ref="canvas" role="img" aria-label="Courbe des visites"></canvas>
                </div>
            </section>

            <section class="{{ $card }}" aria-labelledby="chart-sources">
                <h2 id="chart-sources" class="font-bold text-navy">Sources de trafic</h2>
                <p class="text-xs text-muted">Visiteurs uniques par provenance</p>
                @if (array_sum($sources['data']))
                    <div class="mt-3 h-72" wire:key="sources-{{ $key }}"
                        x-data="chart(@js(['type' => 'doughnut', 'labels' => $sources['labels'], 'datasets' => [['data' => $sources['data']]]]))">
                        <canvas x-ref="canvas" role="img" aria-label="Répartition des sources de trafic"></canvas>
                    </div>
                @else
                    <p class="flex h-72 items-center justify-center text-sm text-muted">Pas encore de visite sur la période.</p>
                @endif
            </section>
        </div>

        {{-- ======================= Appareils + heures ======================= --}}
        <div class="grid gap-4 xl:grid-cols-3 xl:gap-6">
            <section class="{{ $card }}" aria-labelledby="chart-devices">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h2 id="chart-devices" class="font-bold text-navy">Appareils</h2>
                        <p class="text-xs text-muted">Visiteurs uniques</p>
                    </div>
                    @if ($devices['pwa'])
                        <span class="rounded-full bg-primary-light px-2.5 py-1 text-xs font-semibold text-primary" title="Ouvert depuis l'application installée">
                            📱 {{ $n($devices['pwa']) }} via l'app
                        </span>
                    @endif
                </div>
                <div class="mt-3 h-60" wire:key="devices-{{ $key }}"
                    x-data="chart(@js(['type' => 'bar', 'horizontal' => true, 'labels' => $devices['labels'], 'datasets' => [['label' => 'Visiteurs', 'data' => $devices['data']]]]))">
                    <canvas x-ref="canvas" role="img" aria-label="Répartition par appareil"></canvas>
                </div>
            </section>

            <section class="{{ $card }} xl:col-span-2" aria-labelledby="chart-hours">
                <h2 id="chart-hours" class="font-bold text-navy">Heures de pointe</h2>
                <p class="text-xs text-muted">Pages vues par heure de la journée</p>
                <div class="mt-3 h-60" wire:key="hours-{{ $key }}"
                    x-data="chart(@js(['type' => 'bar', 'labels' => $hours['labels'], 'datasets' => [['label' => 'Pages vues', 'data' => $hours['data']]]]))">
                    <canvas x-ref="canvas" role="img" aria-label="Pages vues par heure"></canvas>
                </div>
            </section>
        </div>

        {{-- ======================= Top 10 annonces ======================= --}}
        <section class="{{ $card }}" aria-labelledby="top-title">
            <div class="mb-4 flex items-end justify-between gap-2">
                <div>
                    <h2 id="top-title" class="font-bold text-navy">Annonces les plus vues</h2>
                    <p class="text-xs text-muted">Taux de contact = conversations ouvertes / vues</p>
                </div>
                <a href="{{ route('admin.properties.index', ['sort' => 'views']) }}" wire:navigate class="text-sm font-semibold text-primary hover:underline">Toutes</a>
            </div>

            @if ($top->isEmpty())
                <p class="py-8 text-center text-sm text-muted">Aucune annonce consultée sur la période.</p>
            @else
                <ol class="divide-y divide-line">
                    @foreach ($top as $row)
                        @php $p = $row['property']; @endphp
                        <li class="flex items-center gap-3 py-2.5" wire:key="top-{{ $p->id }}">
                            <span class="w-5 shrink-0 text-center text-sm font-bold text-slate-400 tabular-nums">{{ $loop->iteration }}</span>
                            <span class="size-11 shrink-0 overflow-hidden rounded-lg bg-primary-light">
                                @if ($thumb = $p->coverUrl('thumb')) <img width="400" height="300" src="{{ $thumb }}" alt="" loading="lazy" decoding="async" class="size-full object-cover"> @endif
                            </span>
                            <a href="{{ route('admin.properties.edit', $p) }}" wire:navigate class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-navy hover:text-primary">{{ $p->title }}</span>
                                <span class="block truncate text-xs text-muted"><span class="font-mono">{{ $p->reference }}</span> · {{ $p->commune }} · {{ $p->formatted_price }}</span>
                            </a>
                            <dl class="grid shrink-0 grid-cols-3 gap-3 text-right text-sm sm:gap-6">
                                <div><dt class="text-[11px] text-muted">Vues</dt><dd class="font-bold text-navy tabular-nums">{{ $n($row['views']) }}</dd></div>
                                <div><dt class="text-[11px] text-muted">Conv.</dt><dd class="font-bold text-navy tabular-nums">{{ $row['conversations'] }}</dd></div>
                                <div>
                                    <dt class="text-[11px] text-muted">Contact</dt>
                                    <dd @class(['font-bold tabular-nums', 'text-success' => $row['rate'] >= 5, 'text-navy' => $row['rate'] < 5])>{{ str_replace('.', ',', (string) $row['rate']) }} %</dd>
                                </div>
                            </dl>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>

        {{-- ======================= Communes + types ======================= --}}
        <div class="grid gap-4 md:grid-cols-2 xl:gap-6">
            @foreach (['Communes les plus consultées' => $communes, 'Types de biens les plus consultés' => $types] as $title => $rows)
                <section class="{{ $card }}" aria-label="{{ $title }}">
                    <h2 class="mb-4 font-bold text-navy">{{ $title }}</h2>
                    @php $max = max(array_column($rows, 'total') ?: [1]); @endphp
                    @forelse ($rows as $row)
                        <div class="mb-3 last:mb-0">
                            <div class="mb-1 flex items-center justify-between text-sm">
                                <span class="font-medium text-navy">{{ $row['label'] }}</span>
                                <span class="text-muted tabular-nums">{{ $n($row['total']) }} vues</span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-primary-light">
                                <div class="h-full rounded-full bg-primary transition-[width] duration-700" style="width: {{ round($row['total'] / $max * 100) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="py-6 text-center text-sm text-muted">Pas encore de données.</p>
                    @endforelse
                </section>
            @endforeach
        </div>
</div>
