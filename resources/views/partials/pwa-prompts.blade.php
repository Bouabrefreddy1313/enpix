{{--
    Bannière "Installer l'application" (+ fiche iOS) et toast "Nouvelle version disponible".
    Variables : $install (bool) — afficher la bannière d'installation (layout public uniquement).
--}}

{{-- ======================= Nouvelle version ======================= --}}
<div x-data="updatePrompt" x-show="visible" x-cloak
    x-transition:enter="transition ease-out duration-300" x-transition:enter-start="translate-y-4 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
    class="fixed inset-x-0 bottom-toast z-[85] flex justify-center px-4 lg:bottom-6 lg:justify-start lg:px-6"
    role="status" aria-live="polite">
    <div class="flex w-full max-w-sm items-center gap-3 rounded-2xl bg-navy px-4 py-3 text-white shadow-lg">
        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary">
            @icon('arrow-path', 'outline', 'size-5', ':class="updating && \'animate-spin\'"')
        </span>
        <p class="min-w-0 flex-1 text-sm leading-snug"><span class="font-semibold">Nouvelle version disponible</span><br><span class="text-white/75">Rechargez pour en profiter.</span></p>
        <button type="button" x-on:click="update()" :disabled="updating"
            class="press shrink-0 rounded-xl bg-white px-3 py-2 text-sm font-bold text-primary hover:bg-primary-light disabled:opacity-60">
            Mettre à jour
        </button>
    </div>
</div>

@if ($install ?? false)
    {{-- ======================= Installation ======================= --}}
    <div x-data="installPrompt" x-cloak>
        <div x-show="visible && ! iosSheet"
            x-transition:enter="transition ease-out duration-300" x-transition:enter-start="translate-y-6 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
            x-transition:leave="transition ease-in duration-200" x-transition:leave-end="translate-y-6 opacity-0"
            class="fixed inset-x-0 bottom-fab z-[60] px-3 lg:right-6 lg:bottom-6 lg:left-auto lg:w-96 lg:px-0"
            role="dialog" aria-label="Installer l'application">
            <div class="flex items-center gap-3 rounded-2xl bg-white p-3 shadow-lg ring-1 ring-line">
                <img src="/icons/icon-192.png" alt="" class="size-12 shrink-0 rounded-xl" width="48" height="48">
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-navy">Installer EnPix</p>
                    <p class="text-xs leading-snug text-muted">Frais d'agence {{ \App\Support\Offre::pourcentageTexte() }}, visites dès {{ \App\Support\Offre::fcfa(\App\Support\Offre::visitePremiere(), true) }}. Accès en un geste.</p>
                </div>
                <button type="button" x-on:click="install()" class="press shrink-0 rounded-xl bg-primary px-3.5 py-2 text-sm font-bold text-white hover:bg-primary-hover">
                    Installer
                </button>
                <button type="button" x-on:click="dismiss()" class="press -mr-1 flex size-8 shrink-0 items-center justify-center rounded-full text-muted hover:bg-slate-100" aria-label="Ne plus afficher">
                    @icon('x-mark', 'mini', 'size-4')
                </button>
            </div>
        </div>

        {{-- iOS : pas d'installation automatique, on explique le geste --}}
        <div x-show="iosSheet" class="fixed inset-0 z-[90] flex items-end justify-center" role="dialog" aria-modal="true" aria-labelledby="ios-install-title">
            <div x-show="iosSheet" x-transition.opacity x-on:click="iosSheet = false" class="absolute inset-0 bg-navy/40 backdrop-blur-sm"></div>
            <div x-show="iosSheet"
                x-transition:enter="transition ease-out duration-300" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
                x-transition:leave="transition ease-in duration-200" x-transition:leave-end="translate-y-full"
                class="safe-bottom relative w-full max-w-md rounded-t-3xl bg-white p-5 shadow-lg">
                <div class="mb-4 flex justify-center"><span class="h-1.5 w-10 rounded-full bg-slate-200"></span></div>
                <div class="mb-4 flex items-center gap-3">
                    <img src="/icons/apple-touch-icon.png" alt="" class="size-12 rounded-xl" width="48" height="48">
                    <div>
                        <h2 id="ios-install-title" class="font-bold text-navy">Ajouter EnPix à l'écran d'accueil</h2>
                        <p class="text-xs text-muted">En 2 gestes, depuis Safari</p>
                    </div>
                </div>
                <ol class="space-y-3 text-sm text-navy">
                    <li class="flex items-center gap-3 rounded-xl bg-page p-3">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-white">1</span>
                        <span>Touchez <span class="inline-flex items-center gap-1 font-semibold">Partager
                            <svg class="size-5 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15V3m0 0-4 4m4-4 4 4M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/></svg></span>
                            en bas de l'écran</span>
                    </li>
                    <li class="flex items-center gap-3 rounded-xl bg-page p-3">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-white">2</span>
                        <span>Choisissez <span class="inline-flex items-center gap-1 font-semibold">Sur l'écran d'accueil
                            <svg class="size-5 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M12 8v8M8 12h8"/></svg></span></span>
                    </li>
                </ol>
                <button type="button" x-on:click="dismiss()" class="press mt-5 h-11 w-full rounded-xl bg-primary-light font-semibold text-primary">J'ai compris</button>
            </div>
        </div>
    </div>
@endif
