@use('App\Enums\PropertyStatus')

@php
    $counts = $this->counts;
    $n = fn (PropertyStatus $status) => $counts[$status->value] ?? 0;
    $toFix = $n(PropertyStatus::ACorriger);
    $refused = $n(PropertyStatus::Refuse);
    $views = $this->views;
    $maxViews = max(1, (int) $views->max('total'));
    $total = array_sum($counts);

    $kpis = [
        ['label' => 'En ligne', 'value' => $n(PropertyStatus::Publie), 'icon' => 'globe-alt', 'tone' => 'bg-success-light text-success', 'tab' => 'en-ligne'],
        ['label' => 'En attente', 'value' => $n(PropertyStatus::EnAttente), 'icon' => 'clock', 'tone' => 'bg-primary-light text-primary', 'tab' => 'en-attente'],
        ['label' => 'À corriger', 'value' => $toFix, 'icon' => 'exclamation-triangle', 'tone' => 'bg-warning-light text-amber-700', 'tab' => 'a-corriger'],
        ['label' => 'Refusées', 'value' => $refused, 'icon' => 'x-circle', 'tone' => 'bg-danger-light text-danger', 'tab' => 'refusees'],
        ['label' => 'Vues (30 j)', 'value' => $this->totalViews, 'icon' => 'eye', 'tone' => 'bg-slate-100 text-navy', 'tab' => null],
    ];
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-navy">Bonjour {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }} 👋</h1>
            <p class="text-sm text-muted">Suivez vos annonces et leur validation par l'équipe {{ config('app.name') }}.</p>
        </div>
        @if ($profile?->is_verified)
            <x-badge variant="success">@icon('check-badge', 'solid', 'size-4') Vendeur vérifié</x-badge>
        @endif
    </div>

    {{-- ======================= Alertes ======================= --}}
    @if ($profile?->isSuspended())
        <div class="flex items-start gap-3 rounded-2xl border border-danger/20 bg-danger-light px-4 py-3 text-sm text-danger" role="alert">
            @icon('no-symbol', 'outline', 'mt-px size-5 shrink-0')
            <p><strong>Compte suspendu.</strong> Vos annonces ne sont plus visibles et vous ne pouvez plus publier. Contactez l'équipe {{ config('app.name') }} via la messagerie.</p>
        </div>
    @endif

    @if ($toFix || $refused || $this->pendingChanges)
        <div class="space-y-2">
            @if ($toFix)
                <a href="{{ route('seller.properties.index', ['onglet' => 'a-corriger']) }}" wire:navigate
                    class="press flex items-center gap-3 rounded-2xl border border-warning/30 bg-warning-light px-4 py-3 text-sm font-semibold text-amber-800">
                    @icon('exclamation-triangle', 'outline', 'size-5 shrink-0')
                    <span class="flex-1">{{ $toFix }} annonce{{ $toFix > 1 ? 's' : '' }} à corriger</span>
                    @icon('chevron-right', 'mini', 'size-5')
                </a>
            @endif
            @if ($refused)
                <a href="{{ route('seller.properties.index', ['onglet' => 'refusees']) }}" wire:navigate
                    class="press flex items-center gap-3 rounded-2xl border border-danger/20 bg-danger-light px-4 py-3 text-sm font-semibold text-danger">
                    @icon('x-circle', 'outline', 'size-5 shrink-0')
                    <span class="flex-1">{{ $refused }} annonce{{ $refused > 1 ? 's' : '' }} refusée{{ $refused > 1 ? 's' : '' }} : consultez le motif</span>
                    @icon('chevron-right', 'mini', 'size-5')
                </a>
            @endif
            @if ($this->pendingChanges)
                <p class="flex items-center gap-3 rounded-2xl bg-primary-light px-4 py-3 text-sm font-semibold text-primary">
                    @icon('clock', 'outline', 'size-5 shrink-0')
                    {{ $this->pendingChanges }} modification{{ $this->pendingChanges > 1 ? 's' : '' }} d'annonce en cours de validation
                </p>
            @endif
        </div>
    @endif

    {{-- ======================= KPI ======================= --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
        @foreach ($kpis as $kpi)
            @php $tag = $kpi['tab'] ? 'a' : 'div'; @endphp
            <{{ $tag }} @if ($kpi['tab']) href="{{ route('seller.properties.index', ['onglet' => $kpi['tab']]) }}" wire:navigate @endif
                @class(['rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60', 'press transition hover:-translate-y-0.5 hover:shadow-md' => $kpi['tab']])>
                <span class="flex size-10 items-center justify-center rounded-xl {{ $kpi['tone'] }}">@icon($kpi['icon'], 'outline', 'size-5')</span>
                <p class="mt-3 text-2xl font-extrabold text-navy tabular-nums">{{ number_format($kpi['value'], 0, ',', ' ') }}</p>
                <p class="text-xs font-medium text-muted">{{ $kpi['label'] }}</p>
            </{{ $tag }}>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-5">
        {{-- ======================= Vues par annonce ======================= --}}
        <section class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-5 lg:col-span-3" aria-labelledby="views-title">
            <div class="mb-4 flex items-center justify-between gap-3">
                <h2 id="views-title" class="font-bold text-navy">Vues par annonce <span class="text-sm font-normal text-muted">· 30 derniers jours</span></h2>
                <p class="flex items-center gap-1.5 text-xs font-semibold text-primary">@icon('user-group', 'mini', 'size-4') {{ $this->interested }} personne{{ $this->interested > 1 ? 's' : '' }} intéressée{{ $this->interested > 1 ? 's' : '' }}</p>
            </div>

            @if ($views->isEmpty())
                <p class="py-8 text-center text-sm text-muted">Pas encore de vues. Elles apparaîtront dès que vos annonces seront en ligne.</p>
            @else
                <ul class="space-y-3">
                    @foreach ($views as $row)
                        <li>
                            <div class="mb-1 flex items-baseline justify-between gap-3 text-sm">
                                <a href="{{ route('seller.properties.show', $row['property']) }}" wire:navigate class="truncate font-medium text-navy hover:text-primary">{{ $row['property']->title }}</a>
                                <span class="shrink-0 font-bold text-navy tabular-nums">{{ $row['total'] }}</span>
                            </div>
                            <div class="h-2.5 overflow-hidden rounded-full bg-primary-light" role="img" aria-label="{{ $row['total'] }} vues">
                                <div class="h-full rounded-full bg-primary" style="width: {{ max(4, round($row['total'] / $maxViews * 100)) }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- ======================= Dernières décisions ======================= --}}
        <section class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-5 lg:col-span-2" aria-labelledby="decisions-title">
            <h2 id="decisions-title" class="mb-4 font-bold text-navy">Dernières décisions</h2>

            @forelse ($this->latestDecisions as $log)
                <a href="{{ route('seller.properties.show', $log->property) }}" wire:navigate class="press -mx-2 flex items-start gap-3 rounded-xl px-2 py-2 hover:bg-page">
                    <span @class(['mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full',
                        'bg-success-light text-success' => $log->to_status === PropertyStatus::Publie,
                        'bg-danger-light text-danger' => $log->to_status === PropertyStatus::Refuse,
                        'bg-warning-light text-amber-700' => $log->to_status === PropertyStatus::ACorriger])>
                        @icon(match ($log->to_status) { PropertyStatus::Publie => 'check', PropertyStatus::Refuse => 'x-mark', default => 'pencil' }, 'mini', 'size-4')
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold text-navy">{{ $log->property?->title }}</span>
                        <span class="block text-xs text-muted">{{ $log->to_status->label() }} · {{ $log->created_at->diffForHumans() }}</span>
                    </span>
                </a>
            @empty
                <p class="py-6 text-center text-sm text-muted">Aucune décision pour l'instant.</p>
            @endforelse
        </section>
    </div>

    @if ($total === 0)
        <div class="rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
            <x-empty-state icon="home-modern" title="Publiez votre premier bien"
                description="Remplissez le formulaire en quelques étapes : notre équipe vérifie l'annonce puis la met en ligne.">
                <x-button :href="route('seller.properties.create')" icon="plus">Publier mon logement à louer</x-button>
            </x-empty-state>
        </div>
    @endif
</div>
