<div class="space-y-4">
    <x-slot:actions>
        <x-button size="sm" :href="route('admin.guides.create')" icon="plus">Nouveau guide</x-button>
    </x-slot:actions>

    <div class="overflow-x-auto rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
        <table class="w-full text-left text-sm">
            <thead class="bg-page text-xs font-semibold tracking-wide text-muted uppercase">
                <tr><th class="px-4 py-3">Titre</th><th class="px-4 py-3">Catégorie</th><th class="px-4 py-3">Statut</th><th class="px-4 py-3 text-right">Vues</th><th class="px-4 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($this->guides as $guide)
                    <tr wire:key="g-{{ $guide->id }}">
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.guides.edit', $guide) }}" wire:navigate class="font-semibold text-navy hover:text-primary">{{ $guide->title }}</a>
                            <p class="text-xs text-muted">Modifié le {{ $guide->updated_at->translatedFormat('j M Y') }}{{ $guide->author ? ' · '.$guide->author->name : '' }}</p>
                        </td>
                        <td class="px-4 py-3 text-muted">{{ $guide->categoryLabel() }}</td>
                        <td class="px-4 py-3"><x-badge :variant="$guide->isPublished() ? 'success' : 'neutral'">{{ $guide->isPublished() ? 'Publié' : 'Brouillon' }}</x-badge></td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $guide->views_count }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ $guide->url() }}" target="_blank" class="mr-3 font-semibold text-primary hover:underline">Voir</a>
                            <button type="button" wire:click="delete({{ $guide->id }})" wire:confirm="Supprimer ce guide ?" class="font-semibold text-danger hover:underline">Supprimer</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-muted">Aucun guide. Lancez « php artisan db:seed --class=GuideSeeder » pour créer les 6 brouillons de départ.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
