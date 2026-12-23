@php
    $sections = [
        'Référencement (SEO)' => [
            'seo__site_name' => ['Nom du site', 'Ajouté aux titres : « … | EnPix »'],
            'seo__default_title' => ['Titre par défaut (accueil)', '60 caractères maximum'],
            'seo__default_description' => ['Description par défaut', '155 caractères conseillés'],
            'seo__og_image' => ['Image de partage par défaut', 'Chemin (/images/partage.jpg) ou URL https, 1200 × 630 px'],
            'seo__google_verification' => ['Google Search Console : code de vérification', 'Valeur « content » de la balise google-site-verification'],
            'seo__bing_verification' => ['Bing Webmaster : code de vérification', 'Valeur « content » de la balise msvalidate.01'],
        ],
        'Réseaux sociaux' => [
            'social__facebook' => ['Page Facebook', 'https://facebook.com/…'],
            'social__instagram' => ['Instagram', 'https://instagram.com/…'],
            'social__tiktok' => ['TikTok', 'https://tiktok.com/@…'],
        ],
        'Offre EnPix (logements gérés par l\'agence)' => [
            'offre__frais_agence_pourcentage' => ['Frais d\'agence EnPix (% d\'un mois de loyer)', 'Ex. 30'],
            'offre__frais_agence_marche_mois' => ['Frais d\'agence habituels ailleurs (mois de loyer)', 'Référence de comparaison, ex. 1'],
            'offre__visite_prix_premiere' => ['Prix de la première visite (FCFA)', 'Ex. 2000'],
            'offre__visite_prix_suivante' => ['Prix des visites suivantes (FCFA)', 'Ex. 1000'],
            'offre__visite_prix_marche' => ['Prix habituel d\'une visite ailleurs (FCFA)', 'Ex. 5000'],
            'offre__caution_mois_defaut' => ['Caution par défaut (mois)', 'Pré-remplie sur les nouvelles annonces de l\'agence'],
            'offre__avance_mois_defaut' => ['Avance par défaut (mois)', null],
        ],
        'Coordonnées de l\'agence (pied de page, Contact, Google)' => [
            'agency__name' => ['Nom de l\'agence', null],
            'agency__phone' => ['Téléphone', 'Ex. +225 07 00 00 00 00'],
            'agency__whatsapp' => ['WhatsApp', 'Numéro au format international, ex. 2250700000000'],
            'agency__email' => ['E-mail', null],
            'agency__street' => ['Adresse (rue, repère)', null],
            'agency__district' => ['Quartier / commune', 'Ex. Cocody Angré'],
            'agency__city' => ['Ville', null],
            'agency__country' => ['Pays (code)', 'CI'],
            'agency__latitude' => ['Latitude', 'Pour la carte de la page Contact'],
            'agency__longitude' => ['Longitude', null],
            'agency__hours' => ['Horaires (texte libre, si le tableau ci-dessous est vide)', 'Ex. Lundi au vendredi : 8 h – 18 h'],
        ],
    ];
@endphp

<div class="mx-auto max-w-3xl space-y-5">
    <div class="flex flex-wrap gap-2 text-sm">
        <a href="{{ route('admin.seo.pages') }}" wire:navigate class="press rounded-xl bg-white px-3.5 py-2 font-semibold text-navy ring-1 ring-line hover:text-primary">Pages de location</a>
        <a href="{{ route('admin.seo.neighborhoods') }}" wire:navigate class="press rounded-xl bg-white px-3.5 py-2 font-semibold text-navy ring-1 ring-line hover:text-primary">Fiches quartiers</a>
        <a href="{{ route('admin.seo.redirects') }}" wire:navigate class="press rounded-xl bg-white px-3.5 py-2 font-semibold text-navy ring-1 ring-line hover:text-primary">Redirections 301</a>
        <a href="{{ route('admin.guides.index') }}" wire:navigate class="press rounded-xl bg-white px-3.5 py-2 font-semibold text-navy ring-1 ring-line hover:text-primary">Guides</a>
        <a href="{{ route('sitemap') }}" target="_blank" class="press rounded-xl bg-white px-3.5 py-2 font-semibold text-navy ring-1 ring-line hover:text-primary">sitemap.xml</a>
    </div>

    <form wire:submit="save" class="space-y-5">
        @foreach ($sections as $title => $fields)
            <section class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-6">
                <h2 class="mb-4 font-bold text-navy">{{ $title }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($fields as $field => [$label, $hint])
                        <div @class(['sm:col-span-2' => in_array($field, ['seo__default_title', 'seo__default_description', 'seo__og_image', 'agency__hours'], true)])>
                            @if ($field === 'seo__default_description')
                                <x-textarea :label="$label" wire:model="values.{{ $field }}" rows="3" :maxlength="160" :hint="$hint" />
                            @else
                                <x-input :label="$label" wire:model="values.{{ $field }}" :hint="$hint" />
                            @endif
                        </div>
                    @endforeach
                </div>
                @if (str_starts_with($title, 'Coordonnées'))
                    {{-- Horaires : message automatique dans le chat en dehors de ces heures --}}
                    <div class="mt-5 border-t border-line pt-4">
                        <p class="text-sm font-semibold text-navy">Horaires d'ouverture</p>
                        <p class="mb-3 text-xs text-muted">En dehors de ces heures, un message automatique répond au client (« Nous sommes fermés, nous vous répondrons demain dès 8 h. »).</p>
                        <div class="space-y-2">
                            @foreach (\App\Support\OpeningHours::DAYS as $day => $dayName)
                                <div class="flex flex-wrap items-center gap-3" wire:key="day-{{ $day }}">
                                    <label class="flex w-32 cursor-pointer items-center gap-2 text-sm text-navy">
                                        <input type="checkbox" wire:model.live="values.agency__horaires.{{ $day }}.open" class="form-checkbox size-5 rounded border-line text-primary">
                                        {{ ucfirst($dayName) }}
                                    </label>
                                    @if ($values['agency__horaires'][$day]['open'] ?? false)
                                        <input type="time" wire:model="values.agency__horaires.{{ $day }}.from" aria-label="Ouverture {{ $dayName }}" class="form-input h-10 rounded-xl border-line text-sm">
                                        <span class="text-muted">–</span>
                                        <input type="time" wire:model="values.agency__horaires.{{ $day }}.to" aria-label="Fermeture {{ $dayName }}" class="form-input h-10 rounded-xl border-line text-sm">
                                    @else
                                        <span class="text-sm text-muted">Fermé</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                @if (str_starts_with($title, 'Offre'))
                    <div class="mt-4 space-y-3">
                        @foreach (['offre__barre_annonce' => 'Afficher la barre d\'annonce en haut du site', 'offre__afficher_compteur' => 'Afficher sur l\'accueil « Déjà X FCFA économisés par nos locataires »'] as $field => $label)
                            <label class="flex cursor-pointer items-center gap-3 text-sm text-navy">
                                <input type="checkbox" wire:model="values.{{ $field }}" class="form-checkbox size-5 rounded border-line text-primary focus:ring-primary/30">
                                {{ $label }}
                            </label>
                        @endforeach
                        <p class="text-xs text-muted">Tous les textes, badges et calculs du site utilisent ces valeurs ; les annonces concernées sont recalculées à l'enregistrement.</p>
                    </div>
                @endif
            </section>
        @endforeach

        <div class="flex justify-end">
            <x-button type="submit" icon="check" loading="save">Enregistrer</x-button>
        </div>
    </form>
</div>
