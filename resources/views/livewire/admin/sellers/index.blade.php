<div class="space-y-5">
    <div class="flex flex-wrap items-center gap-3">
        <div class="relative min-w-60 flex-1">
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">@icon('magnifying-glass', 'outline', 'size-5')</span>
            <input type="search" wire:model.live.debounce.350ms="search" placeholder="Nom, agence, e-mail ou téléphone…" aria-label="Rechercher un vendeur"
                class="form-input h-11 w-full rounded-xl border-line bg-white pl-11 text-sm focus:border-primary focus:ring-4 focus:ring-primary/15">
        </div>
        <select wire:model.live="filter" aria-label="Filtrer" class="form-select h-11 rounded-xl border-line text-sm focus:border-primary focus:ring-4 focus:ring-primary/15">
            <option value="tous">Tous les vendeurs</option>
            <option value="a-verifier">À vérifier</option>
            <option value="verifies">Vérifiés</option>
            <option value="suspendus">Suspendus</option>
        </select>
    </div>

    <div class="space-y-3">
        @forelse ($this->sellers as $seller)
            @php $profile = $seller->sellerProfile; @endphp
            <article wire:key="seller-{{ $seller->id }}" @class(['rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60', 'opacity-70' => $profile?->isSuspended()])>
                <div class="flex flex-wrap items-start gap-3">
                    <x-avatar :user="$seller" class="size-11 text-sm" />
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-2 font-semibold text-navy">
                            {{ $profile?->displayName() ?? $seller->name }}
                            @if ($profile?->is_verified)<x-badge variant="success" size="sm">@icon('check-badge', 'solid', 'size-3.5') Vérifié</x-badge>@endif
                            @if ($profile?->isSuspended())<x-badge variant="danger" size="sm">Suspendu</x-badge>@endif
                        </p>
                        <p class="text-xs text-muted">
                            {{ $profile?->type?->label() ?? 'Vendeur' }}{{ $profile?->agency_name ? ' · '.$seller->name : '' }} · {{ $profile?->commune ?? '—' }} · inscrit {{ $seller->created_at->diffForHumans() }}
                        </p>
                        <p class="mt-1 flex flex-wrap gap-x-4 text-xs">
                            <span class="text-navy">{{ $seller->email }}</span>
                            @if ($seller->phone)<a href="tel:{{ \App\Support\PhoneNumber::e164($seller->phone) }}" class="font-semibold text-primary">{{ \App\Support\PhoneNumber::format($seller->phone) }}</a>@endif
                            @if ($profile?->whatsapp)<a href="https://wa.me/{{ preg_replace('/\D/', '', $profile->whatsapp) }}" target="_blank" rel="noopener" class="font-semibold text-[#128C7E]">WhatsApp</a>@endif
                        </p>
                    </div>

                    <dl class="grid grid-cols-4 gap-2 text-center text-xs">
                        @foreach ([['En ligne', $seller->published_count, 'text-success'], ['Attente', $seller->pending_count, 'text-primary'], ['À corriger', $seller->to_fix_count, 'text-amber-700'], ['Refusées', $seller->refused_count, 'text-danger']] as [$label, $value, $color])
                            <div class="rounded-xl bg-page px-2.5 py-1.5"><dd class="text-base font-bold {{ $color }} tabular-nums">{{ $value }}</dd><dt class="text-muted">{{ $label }}</dt></div>
                        @endforeach
                    </dl>
                </div>

                @if ($editingNotes === $seller->id)
                    <div class="mt-3 space-y-2">
                        <x-textarea label="Notes privées (jamais visibles par le vendeur)" wire:model="notes" rows="3" />
                        <div class="flex justify-end gap-2">
                            <x-button variant="ghost" size="sm" wire:click="$set('editingNotes', null)">Annuler</x-button>
                            <x-button size="sm" wire:click="saveNotes" loading="saveNotes" icon="check">Enregistrer</x-button>
                        </div>
                    </div>
                @elseif ($profile?->notes_admin)
                    <p class="mt-3 rounded-xl bg-warning-light/60 px-3 py-2 text-xs whitespace-pre-line text-amber-900">{{ $profile->notes_admin }}</p>
                @endif

                <div class="mt-3 flex flex-wrap gap-2 border-t border-line pt-3">
                    <x-button size="sm" :variant="$profile?->is_verified ? 'ghost' : 'primary'" icon="check-badge" wire:click="toggleVerified({{ $seller->id }})">
                        {{ $profile?->is_verified ? 'Retirer la vérification' : 'Vérifier le vendeur' }}
                    </x-button>
                    <x-button variant="ghost" size="sm" icon="pencil-square" wire:click="editNotes({{ $seller->id }})">Notes privées</x-button>
                    <x-button variant="ghost" size="sm" icon="chat-bubble-left-right" wire:click="message({{ $seller->id }})">Écrire</x-button>
                    <x-button variant="ghost" size="sm" :icon="$profile?->isSuspended() ? 'lock-open' : 'no-symbol'" class="ml-auto {{ $profile?->isSuspended() ? '' : 'text-danger' }}"
                        wire:click="toggleSuspended({{ $seller->id }})"
                        wire:confirm="{{ $profile?->isSuspended() ? 'Lever la suspension de ce vendeur ?' : 'Suspendre ce vendeur ? Toutes ses annonces seront masquées et il ne pourra plus publier.' }}">
                        {{ $profile?->isSuspended() ? 'Lever la suspension' : 'Suspendre' }}
                    </x-button>
                </div>
            </article>
        @empty
            <div class="rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
                <x-empty-state icon="building-storefront" title="Aucun vendeur" description="Les vendeurs inscrits apparaîtront ici." />
            </div>
        @endforelse
    </div>

    {{ $this->sellers->links() }}
</div>
