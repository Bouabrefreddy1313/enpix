<div class="space-y-5">
    <form wire:submit="save" class="grid gap-3 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:grid-cols-[1fr_1fr_auto_auto] sm:items-end sm:p-5">
        <x-input label="Ancienne adresse" wire:model="from" placeholder="/ancienne-page" />
        <x-input label="Nouvelle adresse" wire:model="to" placeholder="/location/cocody" />
        <x-select label="Type" wire:model.live="code" :options="[301 => '301 (déplacée)', 410 => '410 (supprimée)']" />
        <x-button type="submit" icon="plus" loading="save" class="h-12">Ajouter</x-button>
    </form>

    <input type="search" wire:model.live.debounce.400ms="search" placeholder="Rechercher une adresse…"
        class="form-input h-11 w-full rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">

    <div class="overflow-x-auto rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
        <table class="w-full text-left text-sm">
            <thead class="bg-page text-xs font-semibold tracking-wide text-muted uppercase">
                <tr><th class="px-4 py-3">De</th><th class="px-4 py-3">Vers</th><th class="px-4 py-3">Code</th><th class="px-4 py-3 text-right">Visites</th><th class="px-4 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($this->redirects as $r)
                    <tr wire:key="r-{{ $r->id }}">
                        <td class="px-4 py-3 font-mono text-xs break-all text-navy">{{ $r->from_path }}</td>
                        <td class="px-4 py-3 font-mono text-xs break-all text-muted">{{ $r->to_path ?: '—' }}</td>
                        <td class="px-4 py-3"><x-badge :variant="$r->status_code === 410 ? 'danger' : 'neutral'">{{ $r->status_code }}</x-badge>@if ($r->automatic) <span class="text-xs text-muted">auto</span>@endif</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $r->hits }}</td>
                        <td class="px-4 py-3 text-right"><button type="button" wire:click="delete({{ $r->id }})" wire:confirm="Supprimer cette redirection ?" class="font-semibold text-danger hover:underline">Supprimer</button></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-muted">Aucune redirection.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $this->redirects->links() }}
</div>
