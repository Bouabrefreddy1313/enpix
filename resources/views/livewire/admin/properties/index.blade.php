@use('App\Enums\PropertyStatus')
@use('App\Enums\PropertyType')
@use('App\Enums\TransactionType')

@php
    $columns = [
        ['key' => null, 'label' => '', 'class' => 'w-20'],
        ['key' => 'reference', 'label' => 'Réf.', 'class' => 'w-28'],
        ['key' => 'title', 'label' => 'Annonce', 'class' => ''],
        ['key' => 'price', 'label' => 'Prix', 'class' => 'w-40 text-right'],
        ['key' => 'commune', 'label' => 'Commune', 'class' => 'w-32'],
        ['key' => 'status', 'label' => 'Statut', 'class' => 'w-32'],
        ['key' => 'views', 'label' => 'Vues', 'class' => 'w-20 text-right'],
        ['key' => 'messages', 'label' => 'Msg', 'class' => 'w-20 text-right'],
        ['key' => 'date', 'label' => 'Créée le', 'class' => 'w-28'],
        ['key' => null, 'label' => '', 'class' => 'w-14'],
    ];

    $properties = $this->properties;
    $inTrash = $status === 'corbeille';
    $publicUrl = fn ($p) => \Illuminate\Support\Facades\Route::has('properties.show') && $p->isPublished() ? route('properties.show', $p) : null;
@endphp

<div>
    <x-slot:actions>
        <x-button :href="route('admin.properties.create')" icon="plus">Nouvelle annonce</x-button>
    </x-slot:actions>

    {{-- ======================= Filtres ======================= --}}
    <div x-data="{ filtersOpen: false }" class="mb-5 rounded-2xl bg-card p-3 shadow-sm ring-1 ring-line/60 sm:p-4">
        <div class="flex gap-2">
            <div class="relative flex-1">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                    @icon('magnifying-glass', 'outline', 'size-5')
                </span>
                <input type="search" wire:model.live.debounce.350ms="search" placeholder="Référence, titre, quartier…"
                    aria-label="Rechercher une annonce"
                    class="form-input h-11 w-full rounded-xl border-line bg-white pr-10 pl-11 text-base text-navy placeholder:text-slate-400 focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                <span wire:loading.flex wire:target="search" class="absolute inset-y-0 right-0 hidden items-center pr-3.5 text-primary">
                    <svg class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                </span>
            </div>

            <button type="button" x-on:click="filtersOpen = !filtersOpen" :aria-expanded="filtersOpen"
                class="press relative flex h-11 items-center gap-2 rounded-xl border border-line bg-white px-3.5 text-sm font-semibold text-navy lg:hidden">
                @icon('adjustments-horizontal', 'outline', 'size-5')
                <span class="sr-only sm:not-sr-only">Filtres</span>
                @if ($this->hasFilters)
                    <span class="absolute -top-1 -right-1 size-3 rounded-full bg-primary ring-2 ring-white"></span>
                @endif
            </button>
        </div>

        <div class="mt-3 grid-cols-2 gap-2 lg:grid! lg:grid-cols-5" :class="filtersOpen ? 'grid' : 'hidden'">
            <select wire:model.live="status" aria-label="Statut" class="form-select h-11 rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                <option value="">Tous les statuts</option>
                @foreach (PropertyStatus::cases() as $case)
                    <option value="{{ $case->value }}">{{ $case->label() }}</option>
                @endforeach
                <option value="corbeille">🗑 Corbeille</option>
            </select>

            <select wire:model.live="type" aria-label="Type" class="form-select h-11 rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                <option value="">Tous les types</option>
                @foreach (PropertyType::options() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>

            <select wire:model.live="transaction" aria-label="Transaction" class="form-select h-11 rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                <option value="">Location et vente</option>
                @foreach (TransactionType::options() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>

            <select wire:model.live="commune" aria-label="Commune" class="form-select h-11 rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                <option value="">Toutes les communes</option>
                @foreach (config('immo.communes') as $c)
                    <option value="{{ $c }}">{{ $c }}</option>
                @endforeach
            </select>

            <button type="button" wire:click="resetFilters" @disabled(! $this->hasFilters)
                class="press col-span-2 h-11 rounded-xl text-sm font-semibold text-muted hover:bg-slate-50 hover:text-navy disabled:opacity-40 lg:col-span-1">
                Réinitialiser
            </button>
        </div>
    </div>

    <div class="mb-3 flex items-center justify-between text-sm text-muted">
        <p>
            <span class="font-semibold text-navy">{{ $properties->total() }}</span>
            {{ $properties->total() > 1 ? 'annonces' : 'annonce' }}{{ $inTrash ? ' dans la corbeille' : '' }}
        </p>
    </div>

    @if ($properties->isEmpty())
        <div class="rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
            <x-empty-state
                :icon="$inTrash ? 'trash' : 'home-modern'"
                :title="$this->hasFilters ? 'Aucune annonce ne correspond' : 'Aucune annonce pour le moment'"
                :description="$this->hasFilters ? 'Modifiez la recherche ou réinitialisez les filtres.' : 'Créez votre première annonce avec photos et vidéos.'">
                @if ($this->hasFilters)
                    <x-button variant="outline" wire:click="resetFilters">Réinitialiser les filtres</x-button>
                @else
                    <x-button :href="route('admin.properties.create')" icon="plus">Nouvelle annonce</x-button>
                @endif
            </x-empty-state>
        </div>
    @else
        <div wire:loading.delay.class="opacity-60" wire:target="search,status,type,transaction,commune,sortBy,resetFilters,gotoPage,nextPage,previousPage" class="transition-opacity">

            {{-- ======================= Desktop : tableau ======================= --}}
            <div class="hidden overflow-x-auto rounded-2xl bg-card shadow-sm ring-1 ring-line/60 lg:block">
                <table class="w-full min-w-[960px] text-sm">
                    <thead>
                        <tr class="border-b border-line text-left text-xs font-semibold tracking-wide text-muted uppercase">
                            @foreach ($columns as $col)
                                <th scope="col" class="px-3 py-3 first:pl-4 last:pr-4 {{ $col['class'] }}"
                                    @if ($col['key'] && $sort === $col['key']) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                    @if ($col['key'])
                                        <button type="button" wire:click="sortBy('{{ $col['key'] }}')"
                                            class="group inline-flex items-center gap-1 uppercase hover:text-navy {{ $sort === $col['key'] ? 'text-primary' : '' }}">
                                            {{ $col['label'] }}
                                            @if ($sort === $col['key'])
                                                @icon($direction === 'asc' ? 'chevron-up' : 'chevron-down', 'micro', 'size-4')
                                            @else
                                                @icon('chevron-up-down', 'micro', 'size-4 opacity-0 group-hover:opacity-60')
                                            @endif
                                        </button>
                                    @else
                                        <span class="sr-only">{{ $loop->first ? 'Photo' : 'Actions' }}</span>
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($properties as $property)
                            <tr wire:key="row-{{ $property->id }}" class="transition-colors hover:bg-page/60">
                                <td class="py-2.5 pr-3 pl-4">
                                    @include('livewire.admin.properties.partials.thumb', ['property' => $property, 'size' => 'h-12 w-16'])
                                </td>
                                <td class="px-3 py-2.5 font-mono text-xs font-semibold text-muted">{{ $property->reference }}</td>
                                <td class="max-w-0 px-3 py-2.5">
                                    <a href="{{ route('admin.properties.edit', $property) }}" wire:navigate class="block truncate font-semibold text-navy hover:text-primary">
                                        {{ $property->title }}
                                    </a>
                                    <p class="mt-0.5 flex items-center gap-1.5 text-xs text-muted">
                                        {{ $property->type->label() }} · {{ $property->transaction->label() }}
                                        @if ($property->is_featured)
                                            <span class="inline-flex items-center gap-0.5 font-semibold text-warning">@icon('star', 'micro', 'size-3.5') En avant</span>
                                        @endif
                                    </p>
                                </td>
                                <td class="px-3 py-2.5 text-right font-semibold whitespace-nowrap text-navy">{{ $property->formatted_price }}</td>
                                <td class="px-3 py-2.5 text-muted">{{ $property->commune }}</td>
                                <td class="px-3 py-2.5">
                                    @include('livewire.admin.properties.partials.status-menu', ['property' => $property, 'inTrash' => $inTrash])
                                </td>
                                <td class="px-3 py-2.5 text-right text-muted tabular-nums">{{ number_format($property->views_count, 0, ',', ' ') }}</td>
                                <td class="px-3 py-2.5 text-right tabular-nums">
                                    <span @class(['font-semibold text-primary' => $property->messages_count > 0, 'text-muted' => $property->messages_count === 0])>{{ $property->messages_count }}</span>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-muted">{{ $property->created_at->translatedFormat('d M Y') }}</td>
                                <td class="py-2.5 pr-4 pl-3 text-right">
                                    @include('livewire.admin.properties.partials.actions-menu', ['property' => $property, 'inTrash' => $inTrash, 'publicUrl' => $publicUrl($property)])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- ======================= Mobile : cartes ======================= --}}
            <ul class="space-y-3 lg:hidden">
                @foreach ($properties as $property)
                    <li wire:key="card-{{ $property->id }}" class="rounded-2xl bg-card p-3 shadow-sm ring-1 ring-line/60">
                        <div class="flex gap-3">
                            <a href="{{ route('admin.properties.edit', $property) }}" wire:navigate class="press shrink-0">
                                @include('livewire.admin.properties.partials.thumb', ['property' => $property, 'size' => 'h-20 w-24'])
                            </a>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="font-mono text-[11px] font-semibold text-muted">{{ $property->reference }}</p>
                                    @include('livewire.admin.properties.partials.actions-menu', ['property' => $property, 'inTrash' => $inTrash, 'publicUrl' => $publicUrl($property)])
                                </div>
                                <a href="{{ route('admin.properties.edit', $property) }}" wire:navigate class="-mt-1 line-clamp-2 text-sm leading-snug font-semibold text-navy">
                                    {{ $property->title }}
                                </a>
                                <p class="mt-1 text-sm font-bold text-primary">{{ $property->formatted_price }}</p>
                            </div>
                        </div>

                        <div class="mt-3 flex items-center justify-between gap-2 border-t border-line pt-3">
                            @include('livewire.admin.properties.partials.status-menu', ['property' => $property, 'inTrash' => $inTrash])

                            <div class="flex items-center gap-3 text-xs text-muted">
                                <span class="inline-flex items-center gap-1" title="Vues">@icon('eye', 'micro', 'size-4') {{ $property->views_count }}</span>
                                <span class="inline-flex items-center gap-1" title="Messages reçus">@icon('chat-bubble-left', 'micro', 'size-4') {{ $property->messages_count }}</span>
                                <span>{{ $property->created_at->translatedFormat('d/m/y') }}</span>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="mt-5">
                {{ $properties->links() }}
            </div>
        </div>
    @endif

    {{-- ======================= Confirmation de suppression ======================= --}}
    <x-modal name="confirm-property-delete" title="Supprimer cette annonce ?">
        <p class="text-sm leading-relaxed text-muted">
            @if ($this->deletingProperty)
                L'annonce <span class="font-semibold text-navy">{{ $this->deletingProperty->reference }} — {{ $this->deletingProperty->title }}</span>
                sera retirée du site et placée dans la corbeille.
            @endif
            Vous pourrez la restaurer depuis le filtre « Corbeille ».
        </p>

        <x-slot:footer>
            <x-button variant="outline" x-on:click="$dispatch('close-modal', 'confirm-property-delete')">Annuler</x-button>
            <x-button variant="danger" wire:click="delete" loading="delete" icon="trash">Supprimer</x-button>
        </x-slot:footer>
    </x-modal>
</div>
