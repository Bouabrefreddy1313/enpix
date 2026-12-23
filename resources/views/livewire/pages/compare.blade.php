<div class="mx-auto max-w-5xl px-4 pt-4 lg:px-8 lg:pt-8">
    <a href="{{ route('favorites.index') }}" wire:navigate class="mb-3 inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">@icon('arrow-left', 'mini', 'size-4') Mes favoris</a>
    <h1 class="mb-4 text-2xl font-bold text-navy">Comparer</h1>

    @if ($properties->count() < 2)
        <div class="rounded-2xl bg-card shadow-sm">
            <x-empty-state icon="scale" title="Choisissez 2 ou 3 favoris" description="Depuis vos favoris, touchez « Comparer » puis sélectionnez les logements.">
                <x-button :href="route('favorites.index')" icon="heart">Mes favoris</x-button>
            </x-empty-state>
        </div>
    @else
        <div class="overflow-x-auto rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
            <table class="w-full min-w-[34rem] table-fixed text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="w-32 p-3 text-left align-bottom text-xs font-semibold text-muted uppercase sm:w-40"><span class="sr-only">Critère</span></th>
                        @foreach ($properties as $p)
                            <th scope="col" class="p-3 text-left align-top font-normal">
                                <a href="{{ $p->url() }}" wire:navigate class="group block">
                                    @if ($cover = $p->coverUrl('card'))
                                        <img src="{{ $cover }}" alt="" width="400" height="300" loading="lazy" class="mb-2 aspect-[4/3] w-full rounded-xl object-cover">
                                    @endif
                                    <span class="line-clamp-2 font-semibold text-navy group-hover:text-primary">{{ $p->title }}</span>
                                    <span class="text-xs text-muted">{{ $p->location }}</span>
                                </a>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($rows as $row)
                        <tr>
                            <th scope="row" class="p-3 text-left text-xs font-semibold text-muted">{{ $row['label'] }}</th>
                            @foreach ($row['values'] as $i => $value)
                                <td @class(['p-3 font-medium', 'bg-[#16A34A]/10 font-bold text-[#15803D]' => $row['best'][$i], 'text-navy' => ! $row['best'][$i]])>
                                    {{ $value }}
                                    @if ($row['best'][$i])<span class="sr-only">(meilleure valeur)</span>@endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-xs text-muted">En vert : la meilleure valeur pour chaque critère.</p>
    @endif
</div>
