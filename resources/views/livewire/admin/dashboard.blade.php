@use('App\Services\DashboardStats')

@php
    $stats = $this->stats;
    $key = $this->chartKey();
    $n = fn ($v) => number_format((float) $v, 0, ',', ' ');
    $card = 'rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-5';
    $periodLabel = $period === 'perso'
        ? 'du '.$stats->from->translatedFormat('j M Y').' au '.$stats->to->translatedFormat('j M Y')
        : mb_strtolower(DashboardStats::PERIODS[$period]);
@endphp

<div class="space-y-6">
    {{-- Notifications push impossibles tant que les clés VAPID ne sont pas configurées sur le serveur --}}
    @unless (config('webpush.vapid.public_key') && config('webpush.vapid.private_key'))
        <div class="flex items-start gap-3 rounded-2xl border border-warning/30 bg-warning-light px-4 py-3 text-sm text-amber-900" role="alert">
            @icon('exclamation-triangle', 'outline', 'mt-px size-5 shrink-0')
            <p>
                <strong>Notifications push désactivées :</strong> les clés VAPID sont absentes du fichier <code>.env</code> du serveur.
                En SSH : <code class="rounded bg-white/70 px-1">php artisan webpush:vapid</code> (une seule fois), puis <code class="rounded bg-white/70 px-1">php artisan optimize</code>.
            </p>
        </div>
    @endunless

    {{-- ======================= Validation & vendeurs ======================= --}}
    @php $moderation = $this->moderation; @endphp
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <a href="{{ route('admin.moderation.index') }}" wire:navigate class="press {{ $card }} flex items-center gap-3 hover:shadow-md">
            <span class="flex size-11 items-center justify-center rounded-xl bg-warning-light text-amber-700">@icon('clipboard-document-check', 'outline', 'size-6')</span>
            <span><span class="block text-2xl font-extrabold text-navy tabular-nums">{{ $moderation['pending'] }}</span><span class="text-sm text-muted">Annonces à valider</span></span>
        </a>
        <div class="{{ $card }} flex items-center gap-3">
            <span class="flex size-11 items-center justify-center rounded-xl bg-primary-light text-primary">@icon('clock', 'outline', 'size-6')</span>
            <span>
                <span class="block text-2xl font-extrabold text-navy tabular-nums">
                    @if ($moderation['avg_hours'] === null) — @elseif ($moderation['avg_hours'] < 1) {{ max(1, (int) round($moderation['avg_hours'] * 60)) }} min @else {{ str_replace('.', ',', (string) $moderation['avg_hours']) }} h @endif
                </span>
                <span class="text-sm text-muted">Temps moyen de validation</span>
            </span>
        </div>
        <a href="{{ route('admin.sellers.index') }}" wire:navigate class="press {{ $card }} flex items-center gap-3 hover:shadow-md">
            <span class="flex size-11 items-center justify-center rounded-xl bg-success-light text-success">@icon('building-storefront', 'outline', 'size-6')</span>
            <span><span class="block text-2xl font-extrabold text-navy tabular-nums">{{ $moderation['new_sellers'] }}</span><span class="text-sm text-muted">Nouveaux vendeurs</span></span>
        </a>
    </div>

    {{-- ======================= Offre EnPix ======================= --}}
    @php $offers = $this->offers; $F = fn ($v) => \App\Support\Offre::fcfa($v); @endphp
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <a href="{{ url('/location?avantages=1') }}" target="_blank" class="press {{ $card }} hover:shadow-md">
            <span class="block text-2xl font-extrabold text-navy tabular-nums">{{ $offers['listings'] }}</span>
            <span class="text-sm text-muted">Logements EnPix en ligne (avec avantages)</span>
        </a>
        <div class="{{ $card }}">
            <span class="block text-2xl font-extrabold text-navy tabular-nums">{{ $offers['visits'] }}</span>
            <span class="text-sm text-muted">Demandes de visite (période)</span>
        </div>
        <div class="{{ $card }}">
            <span class="block text-xl font-extrabold text-[#16A34A] tabular-nums">{{ $F($offers['announced']) }}</span>
            <span class="text-sm text-muted">Économies annoncées aux locataires intéressés</span>
        </div>
        <div class="{{ $card }}">
            <span class="block text-xl font-extrabold text-[#16A34A] tabular-nums">{{ $F($offers['realized']) }}</span>
            <span class="text-sm text-muted">Déjà économisés (logements loués)</span>
        </div>
    </div>

    {{-- ======================= Codes de connexion (coûts) — si la connexion par code est activée ======================= --}}
    @if (config('otp.enabled'))
    @php $otp = $this->otp; @endphp
    <div class="{{ $card }} flex flex-wrap items-center gap-x-8 gap-y-3">
        <span class="flex items-center gap-3">
            <span class="flex size-11 items-center justify-center rounded-xl bg-primary-light text-primary">@icon('device-phone-mobile', 'outline', 'size-6')</span>
            <span class="text-sm font-semibold text-navy">Codes de connexion envoyés<span class="block text-xs font-normal text-muted">Driver : {{ config('otp.driver') }}</span></span>
        </span>
        @foreach (['today' => 'Aujourd\'hui', 'month' => 'Ce mois'] as $key => $label)
            <span class="text-sm text-muted">{{ $label }} :
                <strong class="text-navy tabular-nums">{{ $otp[$key]['sms'] ?? 0 }}</strong> SMS ·
                <strong class="text-navy tabular-nums">{{ $otp[$key]['whatsapp'] ?? 0 }}</strong> WhatsApp</span>
        @endforeach
        @if ($otp['failed_today'])
            <span class="text-sm font-semibold text-danger">{{ $otp['failed_today'] }} échec(s) aujourd'hui</span>
        @endif
    </div>
    @endif

    {{-- ======================= Période ======================= --}}
    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <p class="text-sm text-muted">Statistiques {{ $period === 'aujourdhui' ? "d'aujourd'hui" : ($period === 'perso' ? $periodLabel : 'des '.$periodLabel) }}, comparées à la période précédente.</p>

        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
            <div class="no-scrollbar -mx-4 flex gap-1 overflow-x-auto px-4 sm:mx-0 sm:px-0">
                <div class="inline-flex gap-1 rounded-xl bg-white p-1 shadow-sm ring-1 ring-line/60" role="tablist" aria-label="Période">
                    @foreach (DashboardStats::PERIODS as $value => $label)
                        <button type="button" role="tab" wire:click="setPeriod('{{ $value }}')" aria-selected="{{ $period === $value ? 'true' : 'false' }}"
                            @class([
                                'press rounded-lg px-3 py-1.5 text-sm font-semibold whitespace-nowrap transition',
                                'bg-primary text-white shadow-sm' => $period === $value,
                                'text-muted hover:text-navy' => $period !== $value,
                            ])>{{ $label }}</button>
                    @endforeach
                </div>
            </div>

            @if ($period === 'perso')
                <div class="flex items-center gap-2">
                    <label class="sr-only" for="dash-start">Du</label>
                    <input id="dash-start" type="date" wire:model.live="start" max="{{ now()->toDateString() }}"
                        class="form-input h-10 rounded-xl border-line text-sm text-navy focus:border-primary focus:ring-4 focus:ring-primary/15">
                    <span class="text-sm text-muted">→</span>
                    <label class="sr-only" for="dash-end">Au</label>
                    <input id="dash-end" type="date" wire:model.live="end" max="{{ now()->toDateString() }}"
                        class="form-input h-10 rounded-xl border-line text-sm text-navy focus:border-primary focus:ring-4 focus:ring-primary/15">
                </div>
            @endif
        </div>
    </div>

    <div class="space-y-6 transition-opacity" wire:loading.class="opacity-50" wire:target="setPeriod,start,end">

        {{-- ======================= KPI ======================= --}}
        <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6 xl:gap-4">
            @foreach ($stats->kpis() as $kpi)
                @php
                    $up = $kpi['change'] !== null && $kpi['change'] > 0;
                    $down = $kpi['change'] !== null && $kpi['change'] < 0;
                @endphp
                <{{ $kpi['url'] ? 'a' : 'div' }} @if ($kpi['url']) href="{{ $kpi['url'] }}" wire:navigate @endif
                    x-reveal="{{ $loop->index * 50 }}"
                    class="{{ $card }} {{ $kpi['url'] ? 'press transition hover:shadow-lg' : '' }} flex flex-col">
                    <div class="flex items-center justify-between gap-2">
                        <span class="flex size-9 items-center justify-center rounded-xl bg-primary-light text-primary">
                            @icon($kpi['icon'], 'outline', 'size-5')
                        </span>
                        @if ($kpi['key'] !== 'unread')
                            @if ($kpi['change'] === null)
                                <span class="rounded-full bg-primary-light px-2 py-0.5 text-[11px] font-bold text-primary">Nouveau</span>
                            @else
                                <span @class([
                                    'inline-flex items-center gap-0.5 rounded-full px-2 py-0.5 text-[11px] font-bold tabular-nums',
                                    'bg-success-light text-success' => $up,
                                    'bg-danger-light text-danger' => $down,
                                    'bg-slate-100 text-muted' => ! $up && ! $down,
                                ]) title="Par rapport à la période précédente">
                                    @if ($up) @icon('arrow-trending-up', 'micro', 'size-3.5')
                                    @elseif ($down) @icon('arrow-trending-down', 'micro', 'size-3.5')
                                    @endif
                                    {{ $up ? '+' : '' }}{{ str_replace('.', ',', (string) $kpi['change']) }} %
                                </span>
                            @endif
                        @elseif ($kpi['value'] > 0)
                            <span class="rounded-full bg-danger px-2 py-0.5 text-[11px] font-bold text-white">À traiter</span>
                        @endif
                    </div>
                    <p class="mt-3 text-2xl font-bold text-navy tabular-nums lg:text-3xl">{{ $n($kpi['value']) }}</p>
                    <p class="text-sm font-medium text-muted">{{ $kpi['label'] }}</p>
                    @if ($kpi['hint'])
                        <p class="mt-auto pt-1 text-xs text-slate-400">{{ $kpi['hint'] }}</p>
                    @endif
                </{{ $kpi['url'] ? 'a' : 'div' }}>
            @endforeach
        </div>

        {{-- Graphiques et classements : chargés après l'affichage des indicateurs, rechargés si la période change --}}
        @livewire(\App\Livewire\Admin\Dashboard\Insights::class, ['period' => $period, 'start' => $start, 'end' => $end, 'lazy' => true], key('insights-'.$key))
    </div>

    {{-- Activité récente : chargée quand la section approche de l'écran --}}
    @livewire(\App\Livewire\Admin\Dashboard\RecentActivity::class, ['lazy' => true])
</div>
