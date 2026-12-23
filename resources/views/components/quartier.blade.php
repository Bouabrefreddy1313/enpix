{{--
    Bloc « Le quartier » d'une annonce : accès, transports, proximité (saisis sur l'annonce) et fiche du quartier.
      <x-quartier :property="$p" />
--}}
@props(['property'])

@php
    $p = $property;
    $sheet = \App\Models\Neighborhood::for($p->commune, $p->quartier);
    $item = fn (string $group, ?string $key) => $key ? (config('location.'.$group)[$key] ?? null) : null;
    $road = $item('road_distances', $p->road_distance);
    $rain = $item('rainy_access', $p->rainy_access);
    $transports = collect($p->transports ?? [])->map(fn ($k) => $item('transports', $k))->filter();
    $nearby = collect($p->nearby ?? [])->map(fn ($k) => $item('nearby', $k))->filter();
    $hasInfo = $road || $rain || $transports->isNotEmpty() || $nearby->isNotEmpty() || filled($p->nearby_note);
@endphp

@if ($hasInfo || $sheet?->hasContent())
    <section {{ $attributes->merge(['class' => 'rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 lg:p-5']) }} aria-labelledby="quartier-title">
        <h2 id="quartier-title" class="mb-3 font-bold text-navy">Le quartier : {{ $p->quartier }}</h2>

        @if ($hasInfo)
            <ul class="grid gap-2.5 sm:grid-cols-2">
                @if ($road)
                    <li class="flex items-center gap-2.5 text-sm text-navy"><span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-light text-primary">@icon($road[1], 'outline', 'size-5')</span>{{ $road[0] }}</li>
                @endif
                @if ($rain)
                    <li class="flex items-center gap-2.5 text-sm text-navy">
                        <span @class(['flex size-9 shrink-0 items-center justify-center rounded-lg', 'bg-success-light text-success' => $p->rainy_access === 'bon', 'bg-warning-light text-amber-700' => $p->rainy_access === 'moyen', 'bg-danger-light text-danger' => $p->rainy_access === 'difficile'])>@icon($rain[1], 'outline', 'size-5')</span>{{ $rain[0] }}
                    </li>
                @endif
                @if ($transports->isNotEmpty())
                    <li class="flex items-center gap-2.5 text-sm text-navy"><span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-light text-primary">@icon('truck', 'outline', 'size-5')</span>Transports : {{ $transports->pluck(0)->implode(', ') }}</li>
                @endif
                @foreach ($nearby as [$label, $icon])
                    <li class="flex items-center gap-2.5 text-sm text-navy"><span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-light text-primary">@icon($icon, 'outline', 'size-5')</span>{{ $label }} à proximité</li>
                @endforeach
            </ul>
            @if (filled($p->nearby_note))
                <p class="mt-3 text-sm text-muted">{{ $p->nearby_note }}</p>
            @endif
        @endif

        @if ($sheet?->hasContent())
            <div @class(['space-y-2 text-sm', 'mt-4 border-t border-line pt-4' => $hasInfo])>
                @if ($sheet->ambiance)<p class="font-semibold text-navy">Ambiance : <span class="font-normal text-muted">{{ $sheet->ambiance }}</span></p>@endif
                @if ($sheet->description)<p class="leading-relaxed whitespace-pre-line text-navy/85">{{ $sheet->description }}</p>@endif
                @if (! empty($sheet->highlights))
                    <ul class="flex flex-wrap gap-2 pt-1">
                        @foreach ($sheet->highlights as $highlight)
                            <li class="inline-flex items-center gap-1 rounded-full bg-success-light px-3 py-1 text-xs font-semibold text-success">@icon('check', 'micro', 'size-3.5') {{ $highlight }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
    </section>
@endif
