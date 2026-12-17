@use('App\Enums\PropertyStatus')
@use('App\Livewire\Admin\Moderation\Index')

@php $counts = $this->counts; @endphp

<div class="space-y-5">
    <nav class="no-scrollbar flex gap-2 overflow-x-auto" aria-label="File de validation">
        @foreach (Index::TABS as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" @if ($tab === $key) aria-current="true" @endif
                @class([
                    'press inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-2 text-sm font-semibold whitespace-nowrap',
                    'bg-navy text-white' => $tab === $key,
                    'bg-white text-muted ring-1 ring-line hover:text-navy' => $tab !== $key,
                ])>
                {{ $label }}
                <span @class(['rounded-full px-1.5 text-[11px] leading-5 tabular-nums', 'bg-white/20' => $tab === $key, 'bg-slate-100' => $tab !== $key])>{{ $counts[$key] }}</span>
            </button>
        @endforeach
    </nav>

    @if ($tab === 'a-valider' && $this->properties->isNotEmpty())
        {{-- Validation en lot --}}
        <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-card p-3 shadow-sm ring-1 ring-line/60">
            <p class="text-sm font-semibold text-navy">{{ count($selected) }} sélectionnée(s)</p>
            <label class="flex items-center gap-2 text-sm text-navy">
                <input type="checkbox" wire:model="photosVerified" class="form-checkbox size-5 rounded-md border-line text-primary">
                Photos vérifiées (aucune coordonnée visible)
            </label>
            @error('photosVerified')<p class="w-full text-sm text-danger sm:w-auto">{{ $message }}</p>@enderror
            <x-button size="sm" class="ml-auto" icon="check" wire:click="approveSelected" loading="approveSelected"
                wire:confirm="Approuver les annonces sélectionnées ? Elles seront publiées immédiatement." :disabled="! count($selected)">
                Approuver la sélection
            </x-button>
        </div>
    @endif

    <div class="overflow-hidden rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
        <ul class="divide-y divide-line">
            @forelse ($this->properties as $property)
                @php
                    $cover = $property->media->firstWhere('collection_name', 'cover') ?? $property->media->first();
                    $profile = $property->owner?->sellerProfile;
                    $isChange = $property->hasPendingChanges() && $property->status !== PropertyStatus::EnAttente;
                    $resubmitted = $property->status === PropertyStatus::EnAttente && $property->submissions_count > 1;
                    $contacts = count((array) data_get($property->flags, 'contacts', []));
                @endphp
                <li wire:key="moderation-{{ $property->id }}" class="flex items-center gap-3 p-3 sm:p-4">
                    @if ($tab === 'a-valider')
                        <input type="checkbox" wire:model.live="selected" value="{{ $property->id }}" aria-label="Sélectionner {{ $property->reference }}"
                            class="form-checkbox size-5 shrink-0 rounded-md border-line text-primary">
                    @endif

                    <span class="size-16 shrink-0 overflow-hidden rounded-xl bg-primary-light">
                        @if ($cover)
                            <img src="{{ \App\Support\MediaUrl::available($cover, ['thumb']) }}" alt="" width="400" height="300" loading="lazy" class="size-full object-cover">
                        @endif
                    </span>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            @if ($isChange)
                                <x-badge variant="primary" size="sm">Modification</x-badge>
                            @elseif ($resubmitted)
                                <x-badge variant="warning" size="sm">Corrigée</x-badge>
                            @else
                                <x-badge :variant="$property->status->badge()" size="sm">{{ $property->status === PropertyStatus::EnAttente ? 'Nouvelle' : $property->status->shortLabel() }}</x-badge>
                            @endif
                            @if ($contacts)
                                <x-badge variant="danger" size="sm">@icon('shield-exclamation', 'micro', 'size-3') Coordonnées</x-badge>
                            @endif
                            <span class="font-mono text-[11px] text-muted">{{ $property->reference }}</span>
                        </div>
                        <p class="truncate font-semibold text-navy">{{ $property->title }}</p>
                        <p class="truncate text-xs text-muted">
                            {{ $property->formatted_price }} · {{ $property->commune }} ·
                            {{ $profile?->displayName() ?? $property->owner?->name ?? '—' }}
                            @if ($profile?->is_verified)<span class="text-success">✓</span>@endif
                            · {{ ($property->submitted_at ?? $property->updated_at)->diffForHumans() }}
                        </p>
                    </div>

                    <x-button variant="outline" size="sm" :href="route('admin.moderation.show', $property)" icon-right="arrow-right">Examiner</x-button>
                </li>
            @empty
                <li>
                    <x-empty-state icon="check-badge" title="Rien à valider" description="Toutes les annonces ont été traitées. Bravo !" />
                </li>
            @endforelse
        </ul>
    </div>

    {{ $this->properties->links() }}
</div>
