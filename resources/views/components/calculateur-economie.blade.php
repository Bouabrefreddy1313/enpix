{{--
    Calculateur d'économie (Alpine, aucun appel serveur) : budget de loyer + nombre de maisons à visiter.
    Mêmes règles que App\Support\Offre (valeurs des paramètres). Compteur animé, bouton vers les logements EnPix.
      <x-calculateur-economie />
--}}
@props(['id' => 'calculateur'])

@php $o = \App\Support\Offre::class; @endphp

<section id="{{ $id }}" {{ $attributes->merge(['class' => 'scroll-mt-24 rounded-3xl bg-card p-5 shadow-sm ring-1 ring-line/60 sm:p-7']) }} aria-labelledby="{{ $id }}-title"
    x-data="{
        o: @js($o::pourJs()),
        loyer: 100000,
        visites: 3,
        shown: 0,
        raf: null,
        r(v) { return Math.round(v / 100) * 100 },
        get ailleurs() { return this.loyer * (this.o.caution + this.o.avance) + this.r(this.loyer * this.o.moisMarche) + this.visites * this.o.visiteMarche },
        get enpix() { return this.loyer * (this.o.caution + this.o.avance) + this.r(this.loyer * this.o.pourcentage / 100) + (this.visites > 0 ? this.o.visitePremiere + (this.visites - 1) * this.o.visiteSuivante : 0) },
        get economie() { return Math.max(0, this.ailleurs - this.enpix) },
        fmt(v) { return new Intl.NumberFormat('fr-FR').format(Math.round(v)).replace(/\s/g, '\u00A0') + '\u00A0FCFA' },
        animate() {
            cancelAnimationFrame(this.raf);
            const from = this.shown, to = this.economie, start = performance.now();
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const step = (t) => {
                const k = reduce ? 1 : Math.min(1, (t - start) / 500);
                this.shown = from + (to - from) * (1 - Math.pow(1 - k, 3));
                if (k < 1) this.raf = requestAnimationFrame(step);
            };
            this.raf = requestAnimationFrame(step);
        },
        get url() { return '/location?avantages=1&loyer_max=' + Math.round(this.loyer * 1.15 / 5000) * 5000 },
    }"
    x-init="shown = economie; $watch('economie', () => animate())">
    <h2 id="{{ $id }}-title" class="text-xl font-bold text-navy lg:text-2xl">Calculez votre économie</h2>
    <p class="mt-1 text-sm text-muted">Sur un logement géré par EnPix, comparé aux pratiques habituelles.</p>

    <div class="mt-5 grid gap-6 lg:grid-cols-2">
        <div class="space-y-5">
            <div>
                <label for="{{ $id }}-loyer" class="flex items-baseline justify-between text-sm font-semibold text-navy">
                    Loyer mensuel <span class="text-base font-bold text-primary tabular-nums" x-text="fmt(loyer)"></span>
                </label>
                <input id="{{ $id }}-loyer" type="range" min="25000" max="1000000" step="5000" x-model.number="loyer"
                    class="mt-3 h-2 w-full cursor-pointer appearance-none rounded-full bg-primary-light accent-[#1E5EFF]">
                <div class="mt-1 flex justify-between text-xs text-muted"><span>25 000 F</span><span>1 000 000 F</span></div>
            </div>
            <div>
                <span class="text-sm font-semibold text-navy" id="{{ $id }}-visites-label">Maisons à visiter</span>
                <div class="mt-2 flex items-center gap-3" role="group" aria-labelledby="{{ $id }}-visites-label">
                    <button type="button" x-on:click="visites = Math.max(1, visites - 1)" class="press flex size-11 items-center justify-center rounded-xl bg-slate-100 text-navy hover:bg-primary-light" aria-label="Une maison de moins">@icon('minus', 'mini', 'size-5')</button>
                    <span class="w-10 text-center text-2xl font-bold text-navy tabular-nums" x-text="visites" aria-live="polite"></span>
                    <button type="button" x-on:click="visites = Math.min(20, visites + 1)" class="press flex size-11 items-center justify-center rounded-xl bg-slate-100 text-navy hover:bg-primary-light" aria-label="Une maison de plus">@icon('plus', 'mini', 'size-5')</button>
                </div>
            </div>
        </div>

        <div class="space-y-3">
            <div class="grid grid-cols-2 gap-3">
                <div class="rounded-2xl bg-slate-100 p-4">
                    <p class="text-xs font-semibold text-slate-500 uppercase">Ailleurs en général</p>
                    <p class="mt-1 text-lg font-bold text-slate-600 tabular-nums" x-text="fmt(ailleurs)"></p>
                </div>
                <div class="rounded-2xl bg-primary p-4 text-white">
                    <p class="text-xs font-semibold text-white/80 uppercase">Chez EnPix</p>
                    <p class="mt-1 text-lg font-bold tabular-nums" x-text="fmt(enpix)"></p>
                </div>
            </div>
            <div class="rounded-2xl bg-[#16A34A] p-4 text-white">
                <p class="text-sm font-semibold text-white/90">Vous économisez</p>
                <p class="text-3xl font-extrabold tabular-nums" x-text="fmt(shown)" aria-live="polite"></p>
            </div>
            <a :href="url" wire:navigate class="press flex h-12 items-center justify-center gap-2 rounded-xl bg-navy px-5 font-semibold text-white hover:bg-navy/90">
                Voir les logements à ce budget @icon('arrow-right', 'mini', 'size-5')
            </a>
            <p class="text-xs text-muted">Calcul indicatif : caution {{ $o::cautionDefaut() }} mois + avance {{ $o::avanceDefaut() }} mois + frais d'agence + visites. Avantages valables sur les logements gérés par EnPix.</p>
        </div>
    </div>
</section>
