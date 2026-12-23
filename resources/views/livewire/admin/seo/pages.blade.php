<div class="space-y-4">
    <div class="flex flex-wrap gap-2 text-sm">
        <a href="{{ route('admin.seo.neighborhoods') }}" wire:navigate class="press rounded-xl bg-white px-3.5 py-2 font-semibold text-navy ring-1 ring-line hover:text-primary">Fiches quartiers</a>
        <a href="{{ route('admin.seo.redirects') }}" wire:navigate class="press rounded-xl bg-white px-3.5 py-2 font-semibold text-navy ring-1 ring-line hover:text-primary">Redirections</a>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <input type="search" wire:model.live.debounce.400ms="search" placeholder="Rechercher (cocody, studio…)"
            class="form-input h-11 min-w-0 flex-1 rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
        <select wire:model.live="filter" class="form-select h-11 rounded-xl border-line text-sm text-navy focus:border-primary focus:ring-4 focus:ring-primary/15" aria-label="Filtre">
            <option value="utiles">Avec annonces, texte ou visites</option>
            <option value="indexees">Indexées</option>
            <option value="noindex">Non indexées</option>
            <option value="a-rediger">À rédiger (annonces sans texte)</option>
            <option value="toutes">Toutes</option>
        </select>
    </div>

    <p class="text-sm text-muted">Une page est indexée si elle a au moins {{ config('location.landing_min_listings') }} annonces disponibles ou un texte rédigé (sinon « noindex, follow » et hors sitemap). Vous pouvez forcer le choix dans l'éditeur.</p>

    <div class="overflow-hidden rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
        <table class="w-full text-left text-sm">
            <thead class="bg-page text-xs font-semibold tracking-wide text-muted uppercase">
                <tr><th class="px-4 py-3">Page</th><th class="px-4 py-3 text-right">Annonces</th><th class="hidden px-4 py-3 text-right sm:table-cell">Vues 30 j</th><th class="px-4 py-3">Google</th><th class="px-4 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($this->pages as $row)
                    <tr wire:key="p-{{ $row->path }}">
                        <td class="px-4 py-3">
                            <p class="font-semibold text-navy">{{ $row->h1 }}</p>
                            <a href="{{ url($row->path) }}" target="_blank" class="font-mono text-xs text-muted hover:text-primary">{{ $row->path }}</a>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $row->count }}</td>
                        <td class="hidden px-4 py-3 text-right tabular-nums sm:table-cell">{{ $row->views }}</td>
                        <td class="px-4 py-3">
                            <x-badge :variant="$row->indexable ? 'success' : 'neutral'">{{ $row->indexable ? 'Indexée' : 'Noindex' }}{{ $row->forced !== null ? ' (forcé)' : '' }}</x-badge>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.seo.pages.edit', ['path' => $row->path]) }}" wire:navigate class="font-semibold whitespace-nowrap text-primary hover:underline">{{ $row->written ? 'Modifier le texte' : 'Rédiger le texte' }}</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-muted">Aucune page.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
