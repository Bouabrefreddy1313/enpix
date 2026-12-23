@use('App\Enums\GuideCategory')

<div class="mx-auto max-w-4xl space-y-5">
    <x-slot:actions>
        @if ($guide)
            <x-button variant="ghost" size="sm" :href="$guide->url()" :navigate="false" target="_blank" icon="eye">Voir</x-button>
        @endif
        <x-button variant="ghost" size="sm" :href="route('admin.guides.index')" icon="arrow-left">Guides</x-button>
    </x-slot:actions>

    <form wire:submit="save" class="space-y-5">
        <section class="space-y-4 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-6">
            <x-input label="Titre" wire:model.blur="title" maxlength="160" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input label="Adresse (slug)" wire:model="slug" hint="/guide/… — vide = généré depuis le titre. Une modification après publication crée une redirection 301." />
                <x-select label="Catégorie" wire:model="category" :options="GuideCategory::options()" />
            </div>
            <x-textarea label="Chapeau (résumé)" wire:model="excerpt" rows="2" :maxlength="300" hint="Affiché sous le titre et dans la liste des guides." />
        </section>

        {{-- Éditeur Markdown : barre d'outils + aperçu rendu côté serveur --}}
        <section class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-6"
            x-data="{
                wrap(before, after = before, placeholder = 'texte') {
                    const ta = this.$refs.body, s = ta.selectionStart, e = ta.selectionEnd;
                    const sel = ta.value.slice(s, e) || placeholder;
                    ta.setRangeText(before + sel + after, s, e, 'end');
                    ta.dispatchEvent(new Event('input'));
                    ta.focus();
                },
                line(prefix) {
                    const ta = this.$refs.body, s = ta.selectionStart;
                    const start = ta.value.lastIndexOf('\n', s - 1) + 1;
                    ta.setRangeText(prefix, start, start, 'end');
                    ta.dispatchEvent(new Event('input'));
                    ta.focus();
                },
            }">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-bold text-navy">Contenu <span class="text-sm font-normal text-muted">({{ $words }} mots · {{ max(1, (int) ceil($words / 200)) }} min)</span></h2>
                <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm">
                    <button type="button" wire:click="$set('preview', false)" @class(['rounded-lg px-3 py-1.5 font-semibold', 'bg-white text-primary shadow-sm' => ! $preview, 'text-muted' => $preview])>Écrire</button>
                    <button type="button" wire:click="$set('preview', true)" @class(['rounded-lg px-3 py-1.5 font-semibold', 'bg-white text-primary shadow-sm' => $preview, 'text-muted' => ! $preview])>Aperçu</button>
                </div>
            </div>

            @if ($preview)
                <div class="rich-text min-h-60 rounded-xl border border-line bg-white p-5">{!! $rendered !!}</div>
            @else
                <div class="mb-2 flex flex-wrap gap-1" role="toolbar" aria-label="Mise en forme">
                    @foreach ([
                        ['Titre de section', "line('## ')", 'H2'],
                        ['Sous-titre', "line('### ')", 'H3'],
                        ['Gras', "wrap('**')", 'G'],
                        ['Italique', "wrap('_')", 'I'],
                        ['Liste', "line('- ')", '•'],
                        ['Liste numérotée', "line('1. ')", '1.'],
                        ['Lien', "wrap('[', '](/location/cocody)', 'texte du lien')", 'Lien'],
                        ['Citation / encadré', "line('> ')", '❝'],
                        ['À vérifier', "wrap('[À VÉRIFIER : ', ']', 'information')", '[À VÉRIFIER]'],
                    ] as [$label, $action, $text])
                        <button type="button" x-on:click="{{ $action }}" title="{{ $label }}" aria-label="{{ $label }}"
                            class="press rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs font-bold text-navy hover:bg-primary-light hover:text-primary">{{ $text }}</button>
                    @endforeach
                </div>
                <textarea x-ref="body" wire:model.blur="body" rows="24" spellcheck="true"
                    class="form-textarea w-full rounded-xl border-line font-mono text-sm leading-relaxed text-navy focus:border-primary focus:ring-4 focus:ring-primary/15"
                    placeholder="## Premier titre&#10;&#10;Votre texte…"></textarea>
                <p class="mt-1.5 text-xs text-muted">Markdown : ## titre (alimente le sommaire), **gras**, listes, [lien](/location/cocody). Le HTML est désactivé. Aucun chiffre ni montant non vérifié : utilisez [À VÉRIFIER].</p>
            @endif
        </section>

        <section class="space-y-4 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-6">
            <h2 class="font-bold text-navy">Image, liens et FAQ</h2>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-navy" for="cover">Image de couverture <span class="font-normal text-muted">(1200 × 630 conseillé)</span></label>
                @if ($guide?->coverUrl('card'))<img src="{{ $guide->coverUrl('card') }}" alt="" class="mb-2 h-32 rounded-xl object-cover">@endif
                <input id="cover" type="file" wire:model="cover" accept="image/jpeg,image/png,image/webp" class="block text-sm text-muted">
                @error('cover') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <x-textarea label="Pages de location liées (une par ligne)" wire:model="related_paths" rows="3" hint="Ex. /location/cocody · /location/cocody/appartement-3-pieces — affichées en bas du guide, et le guide apparaît sur ces pages." />
            <div class="space-y-2">
                <div class="flex items-center justify-between"><span class="text-sm font-medium text-navy">FAQ</span><x-button type="button" variant="outline" size="sm" icon="plus" wire:click="addQuestion">Question</x-button></div>
                @foreach ($faq as $i => $item)
                    <div class="space-y-2 rounded-xl border border-line p-3" wire:key="gfaq-{{ $i }}">
                        <x-input label="Question" wire:model="faq.{{ $i }}.q" />
                        <x-textarea label="Réponse" wire:model="faq.{{ $i }}.a" rows="2" />
                        <button type="button" wire:click="removeQuestion({{ $i }})" class="text-sm font-semibold text-danger hover:underline">Supprimer</button>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="space-y-4 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-6" x-data="{ t: $wire.entangle('seo_title'), d: $wire.entangle('seo_description') }">
            <h2 class="font-bold text-navy">Référencement</h2>
            <div>
                <div class="mb-1.5 flex justify-between text-sm"><label for="gt" class="font-medium text-navy">Titre SEO</label><span class="tabular-nums" :class="(t || '').length > 51 ? 'text-danger' : 'text-muted'" x-text="(t || '').length + ' / 51'"></span></div>
                <input id="gt" type="text" x-model="t" maxlength="70" placeholder="{{ $title }}" class="form-input h-11 w-full rounded-xl border-line text-sm text-navy focus:border-primary focus:ring-4 focus:ring-primary/15">
            </div>
            <div>
                <div class="mb-1.5 flex justify-between text-sm"><label for="gd" class="font-medium text-navy">Description SEO</label><span class="tabular-nums" :class="(d || '').length > 155 ? 'text-danger' : 'text-muted'" x-text="(d || '').length + ' / 155'"></span></div>
                <textarea id="gd" rows="2" x-model="d" maxlength="170" placeholder="{{ $excerpt }}" class="form-textarea w-full rounded-xl border-line text-sm text-navy focus:border-primary focus:ring-4 focus:ring-primary/15"></textarea>
            </div>
            <x-select label="Statut" wire:model="status" :options="['brouillon' => 'Brouillon (non visible, non indexé)', 'publie' => 'Publié']" />
        </section>

        <div class="flex justify-end"><x-button type="submit" icon="check" loading="save">Enregistrer</x-button></div>
    </form>
</div>
