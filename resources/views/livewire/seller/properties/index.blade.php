@use('App\Enums\PropertyStatus')
@use('App\Livewire\Seller\Properties\Index')

@php $counts = $this->counts; @endphp

<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-extrabold tracking-tight text-navy">Mes annonces</h1>
        <x-button :href="route('seller.properties.create')" icon="plus">Publier un bien</x-button>
    </div>

    {{-- Onglets --}}
    <nav class="no-scrollbar -mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:px-0" aria-label="Filtrer par statut">
        @foreach (Index::TABS as $key => $tab)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" @if ($this->tab === $key) aria-current="true" @endif
                @class([
                    'press inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-2 text-sm font-semibold whitespace-nowrap transition',
                    'bg-navy text-white' => $this->tab === $key,
                    'bg-white text-muted ring-1 ring-line hover:text-navy' => $this->tab !== $key,
                ])>
                {{ $tab['label'] }}
                <span @class(['rounded-full px-1.5 text-[11px] leading-5 tabular-nums', 'bg-white/20' => $this->tab === $key, 'bg-slate-100' => $this->tab !== $key])>{{ $counts[$key] ?? 0 }}</span>
            </button>
        @endforeach
    </nav>

    <div wire:loading.class="opacity-60" wire:target="tab" class="space-y-3 transition-opacity">
        @forelse ($this->properties as $property)
            @php
                $cover = $property->media->firstWhere('collection_name', 'cover') ?? $property->media->first();
                $thumb = $cover ? \App\Support\MediaUrl::available($cover, ['thumb']) : null;
                $status = $property->status;
            @endphp
            <article wire:key="seller-property-{{ $property->id }}" class="rounded-2xl bg-card p-3 shadow-sm ring-1 ring-line/60 sm:p-4">
                <div class="flex gap-3 sm:gap-4">
                    <a href="{{ route('seller.properties.show', $property) }}" wire:navigate class="size-20 shrink-0 overflow-hidden rounded-xl bg-primary-light sm:size-24">
                        @if ($thumb)
                            <img src="{{ $thumb }}" alt="" width="400" height="300" loading="lazy" decoding="async" class="size-full object-cover">
                        @else
                            <span class="flex size-full items-center justify-center text-primary/40">@icon($property->type->icon(), 'outline', 'size-8')</span>
                        @endif
                    </a>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-badge :variant="$status->badge()" size="sm" dot>{{ $status->shortLabel() }}</x-badge>
                            @if ($property->hasPendingChanges())
                                <x-badge variant="primary" size="sm">Modifications en attente</x-badge>
                            @endif
                            <span class="font-mono text-[11px] text-muted">{{ $property->reference }}</span>
                        </div>
                        <a href="{{ route('seller.properties.show', $property) }}" wire:navigate class="mt-1 block truncate font-semibold text-navy hover:text-primary">{{ $property->title }}</a>
                        <p class="text-sm font-semibold text-primary">{{ $property->formatted_price }}</p>
                        <p class="mt-0.5 flex flex-wrap items-center gap-x-3 text-xs text-muted">
                            <span>{{ $property->location }}</span>
                            <span class="inline-flex items-center gap-1">@icon('eye', 'micro', 'size-3.5') {{ number_format($property->views_count, 0, ',', ' ') }} vues</span>
                            <span class="inline-flex items-center gap-1">@icon('user-group', 'micro', 'size-3.5') {{ $property->interested_count }} intéressé{{ $property->interested_count > 1 ? 's' : '' }}</span>
                        </p>
                    </div>
                </div>

                {{-- Motif / commentaire de l'admin --}}
                @if ($status === PropertyStatus::Refuse && $property->rejection_reason)
                    <p class="mt-3 flex items-start gap-2 rounded-xl bg-danger-light px-3 py-2.5 text-sm text-danger">
                        @icon('x-circle', 'mini', 'mt-0.5 size-4 shrink-0')<span><strong>Motif du refus :</strong> {{ $property->rejection_reason }}</span>
                    </p>
                @elseif ($status === PropertyStatus::ACorriger && $property->admin_comment)
                    <p class="mt-3 flex items-start gap-2 rounded-xl bg-warning-light px-3 py-2.5 text-sm text-amber-800">
                        @icon('pencil-square', 'mini', 'mt-0.5 size-4 shrink-0')<span><strong>À corriger :</strong> {{ $property->admin_comment }}</span>
                    </p>
                @elseif ($status === PropertyStatus::EnAttente)
                    <p class="mt-3 flex items-center gap-2 rounded-xl bg-primary-light px-3 py-2.5 text-sm text-primary">
                        @icon('clock', 'mini', 'size-4 shrink-0') En cours de vérification par l'équipe {{ config('app.name') }}.
                    </p>
                @endif

                {{-- Actions selon le statut --}}
                <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-line pt-3">
                    @can('update', $property)
                        <x-button variant="outline" size="sm" :href="route('seller.properties.edit', $property)" icon="pencil-square">Modifier</x-button>
                    @endcan

                    @can('submit', $property)
                        <x-button size="sm" wire:click="submit({{ $property->id }})" loading="submit({{ $property->id }})" icon="paper-airplane">
                            {{ $status === PropertyStatus::Brouillon ? 'Soumettre' : 'Soumettre à nouveau' }}
                        </x-button>
                    @endcan

                    @can('close', $property)
                        <x-button variant="ghost" size="sm" icon="key"
                            wire:click="close({{ $property->id }}, '{{ $property->transaction->value === 'vente' ? 'vendu' : 'loue' }}')"
                            wire:confirm="Marquer ce bien comme {{ $property->transaction->value === 'vente' ? 'vendu' : 'loué' }} ? Il ne sera plus visible sur le site.">
                            Marquer {{ $property->transaction->value === 'vente' ? 'vendu' : 'loué' }}
                        </x-button>
                    @endcan

                    @can('delete', $property)
                        <x-button variant="ghost" size="sm" icon="trash" class="text-danger" wire:click="delete({{ $property->id }})"
                            wire:confirm="Supprimer définitivement ce brouillon ?">Supprimer</x-button>
                    @endcan

                    <form method="POST" action="{{ route('seller.contact', $property) }}" class="ml-auto">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg px-2 py-1.5 text-xs font-semibold text-muted hover:bg-page hover:text-primary">
                            @icon('chat-bubble-left-right', 'mini', 'size-4') Écrire à {{ config('app.name') }}
                        </button>
                    </form>
                </div>
            </article>
        @empty
            <div class="rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
                <x-empty-state icon="home-modern" title="Aucune annonce ici"
                    description="Publiez un bien : notre équipe le vérifie puis le met en ligne.">
                    <x-button :href="route('seller.properties.create')" icon="plus">Publier un bien</x-button>
                </x-empty-state>
            </div>
        @endforelse
    </div>

    {{ $this->properties->links() }}
</div>
