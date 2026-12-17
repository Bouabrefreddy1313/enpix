@use('App\Enums\PropertyStatus')

@php
    $p = $property;
    $daily = $this->daily;
    $max = max(1, (int) $daily->max('total'));
    $views30 = $daily->sum('total');
@endphp

<div class="space-y-5">
    <a href="{{ route('seller.properties.index') }}" wire:navigate class="inline-flex items-center gap-1.5 text-sm font-semibold text-muted hover:text-primary">
        @icon('arrow-left', 'mini', 'size-4') Mes annonces
    </a>

    <div class="flex flex-wrap items-start justify-between gap-3 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-5">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <x-badge :variant="$p->status->badge()" dot>{{ $p->status->label() }}</x-badge>
                <span class="font-mono text-xs text-muted">{{ $p->reference }}</span>
            </div>
            <h1 class="mt-1 text-xl font-extrabold text-navy">{{ $p->title }}</h1>
            <p class="text-sm font-semibold text-primary">{{ $p->formatted_price }} · <span class="font-normal text-muted">{{ $p->location }}</span></p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($p->isPubliclyVisible())
                <x-button variant="outline" size="sm" :href="route('properties.show', $p)" icon="eye">Voir en ligne</x-button>
            @else
                <x-button variant="outline" size="sm" :href="route('properties.show', $p)" icon="eye">Aperçu</x-button>
            @endif
            @can('update', $p)
                <x-button size="sm" :href="route('seller.properties.edit', $p)" icon="pencil-square">Modifier</x-button>
            @endcan
        </div>
    </div>

    @if ($p->hasPendingChanges())
        <p class="flex items-start gap-2 rounded-2xl bg-primary-light px-4 py-3 text-sm text-primary">
            @icon('clock', 'mini', 'mt-0.5 size-4 shrink-0')
            Vos dernières modifications sont en cours de validation. La version actuelle reste affichée en attendant.
        </p>
    @endif

    <div class="grid grid-cols-3 gap-3">
        @foreach ([['Vues totales', $p->views_count, 'eye'], ['Vues (30 j)', $views30, 'chart-bar'], ['Intéressés', $this->interested, 'user-group']] as [$label, $value, $icon])
            <div class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60">
                <span class="text-primary">@icon($icon, 'outline', 'size-5')</span>
                <p class="mt-2 text-2xl font-extrabold text-navy tabular-nums">{{ number_format($value, 0, ',', ' ') }}</p>
                <p class="text-xs text-muted">{{ $label }}</p>
            </div>
        @endforeach
    </div>
    <p class="-mt-2 text-xs text-muted">« Intéressés » : personnes ayant écrit à {{ config('app.name') }} au sujet de ce bien. Notre équipe vous contacte pour organiser les visites.</p>

    {{-- Vues par jour --}}
    <section class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-5" aria-labelledby="daily-title">
        <h2 id="daily-title" class="mb-4 font-bold text-navy">Vues des 30 derniers jours</h2>
        <div class="flex h-36 items-end gap-[3px]" role="img" aria-label="{{ $views30 }} vues sur 30 jours">
            @foreach ($daily as $day)
                <div class="group relative flex-1 rounded-t bg-primary/80 transition hover:bg-primary" style="height: {{ max(2, round($day['total'] / $max * 100)) }}%"
                    title="{{ \Illuminate\Support\Carbon::parse($day['day'])->translatedFormat('j M') }} : {{ $day['total'] }} vue(s)"></div>
            @endforeach
        </div>
        <div class="mt-2 flex justify-between text-[11px] text-muted">
            <span>{{ now()->subDays(29)->translatedFormat('j M') }}</span><span>Aujourd'hui</span>
        </div>
    </section>

    {{-- Historique (version simplifiée) --}}
    <section class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-5" aria-labelledby="timeline-title">
        <h2 id="timeline-title" class="mb-4 font-bold text-navy">Historique</h2>
        <ol class="relative space-y-4 border-l-2 border-line pl-5">
            @forelse ($this->timeline as $log)
                <li class="relative">
                    <span class="absolute top-1 -left-[27px] size-3 rounded-full bg-primary ring-4 ring-white"></span>
                    <p class="text-sm font-semibold text-navy">{{ $log->to_status->label() }}</p>
                    @if ($log->comment && in_array($log->to_status, [PropertyStatus::Refuse, PropertyStatus::ACorriger], true))
                        <p class="text-sm text-muted">{{ $log->comment }}</p>
                    @endif
                    <p class="text-xs text-slate-400">{{ $log->created_at->translatedFormat('j F Y à H:i') }}</p>
                </li>
            @empty
                <li class="text-sm text-muted">Aucun événement.</li>
            @endforelse
        </ol>
    </section>
</div>
