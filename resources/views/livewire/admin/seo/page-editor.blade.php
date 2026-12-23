<div class="mx-auto max-w-3xl space-y-5">
    <x-slot:actions>
        <x-button variant="ghost" size="sm" :href="route('admin.seo.pages')" icon="arrow-left">Pages</x-button>
    </x-slot:actions>

    <div class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-6">
        <p class="font-mono text-xs text-muted">{{ $path }}</p>
        <h2 class="mt-1 text-lg font-bold text-navy">{{ $auto['h1'] }}</h2>
        <p class="mt-1 text-sm text-muted">{{ $auto['stats']['count'] }} annonce(s) disponible(s)@if ($auto['stats']['min']) · loyers {{ \App\Models\Property::money($auto['stats']['min']) }} – {{ \App\Models\Property::money($auto['stats']['max']) }}@endif.
            Les champs vides utilisent le texte automatique (construit à partir des vraies annonces).</p>
        <a href="{{ url($path) }}" target="_blank" class="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">Voir la page @icon('arrow-top-right-on-square', 'micro', 'size-4')</a>
    </div>

    <form wire:submit="save" class="space-y-5">
        <section class="space-y-4 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-6" x-data="{ t: $wire.entangle('title').live, d: $wire.entangle('meta_description').live }">
            <h3 class="font-bold text-navy">Google</h3>
            <div>
                <div class="mb-1.5 flex justify-between text-sm"><label for="t" class="font-medium text-navy">Titre</label>
                    <span class="tabular-nums" :class="(t || '').length > 51 ? 'text-danger font-semibold' : 'text-muted'" x-text="(t || '').length + ' / 51 (+ « | EnPix »)'"></span></div>
                <input id="t" type="text" x-model.debounce.400ms="t" maxlength="70" placeholder="{{ $auto['title'] }}" class="form-input h-11 w-full rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
            </div>
            <div>
                <div class="mb-1.5 flex justify-between text-sm"><label for="d" class="font-medium text-navy">Description</label>
                    <span class="tabular-nums" :class="(d || '').length > 155 ? 'text-danger font-semibold' : 'text-muted'" x-text="(d || '').length + ' / 155'"></span></div>
                <textarea id="d" rows="3" x-model.debounce.400ms="d" maxlength="170" class="form-textarea w-full rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm"></textarea>
            </div>
            <div class="rounded-xl bg-white p-4 ring-1 ring-line" aria-label="Aperçu Google">
                <p class="mb-1 text-xs text-muted">Aperçu Google</p>
                <p class="truncate text-xs text-slate-600">{{ $preview['url'] }}</p>
                <p class="mt-0.5 line-clamp-1 text-lg text-[#1a0dab]">{{ $preview['title'] }}</p>
                <p class="line-clamp-2 text-sm text-slate-600">{{ $preview['description'] }}</p>
            </div>
            <x-select label="Indexation" wire:model="index" :options="['auto' => 'Automatique (≥ '.config('location.landing_min_listings').' annonces ou texte rédigé)', '1' => 'Toujours indexer', '0' => 'Ne pas indexer (noindex, follow)']" />
        </section>

        <section class="space-y-4 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-6">
            <h3 class="font-bold text-navy">Contenu de la page</h3>
            <x-input label="Titre H1" wire:model="h1" :placeholder="$auto['h1']" maxlength="120" />
            <x-textarea label="Introduction (sous le titre)" wire:model="intro" rows="4" :maxlength="2000" hint="2 à 4 phrases. Texte brut." />
            <x-textarea label="Texte de bas de page (Markdown : ## titres, listes, [liens](/location/cocody))" wire:model="bottom_content" rows="14" :maxlength="30000"
                hint="Quartiers, transports, loyers observés, conseils. N'inventez aucun chiffre : vérifiez chaque montant." />
        </section>

        <section class="space-y-3 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-6">
            <div class="flex items-center justify-between"><h3 class="font-bold text-navy">FAQ <span class="text-sm font-normal text-muted">(vide = questions automatiques)</span></h3>
                <x-button type="button" variant="outline" size="sm" icon="plus" wire:click="addQuestion">Question</x-button></div>
            @foreach ($faq as $i => $item)
                <div class="space-y-2 rounded-xl border border-line p-3" wire:key="faq-{{ $i }}">
                    <x-input label="Question {{ $i + 1 }}" wire:model="faq.{{ $i }}.q" maxlength="200" />
                    <x-textarea label="Réponse" wire:model="faq.{{ $i }}.a" rows="3" :maxlength="1500" />
                    <button type="button" wire:click="removeQuestion({{ $i }})" class="text-sm font-semibold text-danger hover:underline">Supprimer</button>
                </div>
            @endforeach
        </section>

        <div class="flex justify-end"><x-button type="submit" icon="check" loading="save">Enregistrer</x-button></div>
    </form>
</div>
