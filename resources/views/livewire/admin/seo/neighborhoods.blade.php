<div class="space-y-5">
    <x-slot:actions>
        <x-button size="sm" icon="plus" wire:click="create">Nouvelle fiche</x-button>
    </x-slot:actions>

    @if ($editingId !== null)
        <form wire:submit="save" class="space-y-4 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-6">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-select label="Commune" wire:model="commune" :options="config('immo.communes')" placeholder="Choisir…" />
                <x-input label="Quartier" wire:model="name" placeholder="Ex. Angré 8e tranche" hint="Même orthographe que sur les annonces." />
            </div>
            <x-input label="Ambiance" wire:model="ambiance" maxlength="255" placeholder="Ex. Résidentiel et calme, animé le soir près du carrefour" />
            <x-textarea label="Description" wire:model="description" rows="6" :maxlength="5000" hint="Texte unique : accès, commerces, écoles, vie du quartier. Évitez les montants non vérifiés." />
            <x-textarea label="Points forts (un par ligne)" wire:model="highlights" rows="4" placeholder="Proche du goudron&#10;Marché à 5 min" />
            <div class="flex justify-end gap-2">
                <x-button variant="ghost" wire:click="$set('editingId', null)">Annuler</x-button>
                <x-button type="submit" icon="check" loading="save">Enregistrer</x-button>
            </div>
        </form>
    @endif

    @if ($this->missing)
        <section class="rounded-2xl bg-warning-light/60 p-4">
            <h2 class="mb-2 text-sm font-bold text-navy">Quartiers des annonces sans fiche</h2>
            <div class="flex flex-wrap gap-2">
                @foreach ($this->missing as $row)
                    <button type="button" wire:click="create(@js($row->commune), @js($row->quartier))" class="press rounded-full bg-white px-3 py-1.5 text-sm font-medium text-navy ring-1 ring-line hover:text-primary">
                        {{ $row->quartier }} <span class="text-muted">({{ $row->commune }}, {{ $row->total }})</span>
                    </button>
                @endforeach
            </div>
        </section>
    @endif

    <select wire:model.live="filter" class="form-select h-11 rounded-xl border-line text-sm text-navy" aria-label="Commune">
        <option value="">Toutes les communes</option>
        @foreach (config('immo.communes') as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
    </select>

    <div class="divide-y divide-line overflow-hidden rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
        @forelse ($this->neighborhoods as $n)
            <div class="flex items-center justify-between gap-3 px-4 py-3" wire:key="n-{{ $n->id }}">
                <div class="min-w-0">
                    <p class="font-semibold text-navy">{{ $n->name }} <span class="text-sm font-normal text-muted">· {{ $n->commune }}</span></p>
                    <p class="truncate text-xs text-muted">{{ $n->ambiance ?: \Illuminate\Support\Str::limit($n->description, 90) }}</p>
                </div>
                <div class="flex shrink-0 gap-3 text-sm">
                    <button type="button" wire:click="edit({{ $n->id }})" class="font-semibold text-primary hover:underline">Modifier</button>
                    <button type="button" wire:click="delete({{ $n->id }})" wire:confirm="Supprimer cette fiche ?" class="font-semibold text-danger hover:underline">Supprimer</button>
                </div>
            </div>
        @empty
            <p class="px-4 py-10 text-center text-sm text-muted">Aucune fiche quartier.</p>
        @endforelse
    </div>
</div>
