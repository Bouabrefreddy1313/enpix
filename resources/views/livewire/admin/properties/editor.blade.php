@use('App\Enums\PricePeriod')
@use('App\Enums\PropertyFeature')
@use('App\Enums\PropertyStatus')
@use('App\Enums\PropertyType')
@use('App\Enums\TransactionType')
@use('App\Livewire\Admin\Properties\Editor')
@use('App\Services\PropertyMediaService')

@php
    $steps = Editor::STEPS;
    $total = count($steps);
    $isEdit = (bool) $property;
    $hasRooms = $form->type === '' || PropertyType::from($form->type)->hasRooms();
    $isPublished = $property?->status === PropertyStatus::Publie;
    $seller = $this->isSellerMode();
    // Vendeur : coordonnées interdites dans le titre et la description (masquées à l'enregistrement)
    $contactsFound = $seller && (\App\Support\ContactScrubber::contains($form->title) || \App\Support\ContactScrubber::contains($form->description));
    $sellerPublished = $seller && $property && in_array($property->status, [PropertyStatus::Publie, PropertyStatus::Reserve], true);
@endphp

<div x-data="{ busy: false }" x-on:media-busy.window="busy = $event.detail" class="mx-auto max-w-4xl">
    <x-slot:actions>
        @if ($isEdit)
            <x-badge :variant="$property->status->badge()" dot>{{ $property->status->label() }}</x-badge>
        @endif
        <x-button variant="ghost" size="sm" :href="$this->backUrl()" icon="arrow-left">Retour</x-button>
    </x-slot:actions>

    {{-- ======================= Progression ======================= --}}
    <div class="mb-5 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-5">
        <div class="mb-3 flex items-baseline justify-between gap-3">
            <p class="text-sm font-semibold text-navy">
                Étape {{ $step }} <span class="font-normal text-muted">sur {{ $total }}</span>
                <span class="text-muted">·</span> {{ $steps[$step] }}
            </p>
            <p class="text-xs font-semibold text-primary tabular-nums">{{ (int) round($step / $total * 100) }} %</p>
        </div>

        <div class="h-2 overflow-hidden rounded-full bg-primary-light" role="progressbar" aria-valuemin="1" aria-valuemax="{{ $total }}" aria-valuenow="{{ $step }}">
            <div class="h-full rounded-full bg-primary transition-[width] duration-500 ease-out" style="width: {{ $step / $total * 100 }}%"></div>
        </div>

        <ol class="mt-4 grid grid-cols-5 gap-1">
            @foreach ($steps as $n => $label)
                @php
                    $done = $n < $step || ($n <= $maxStep && $n !== $step);
                    $reachable = $n <= $maxStep;
                @endphp
                <li>
                    <button type="button" wire:click="goToStep({{ $n }})" x-bind:disabled="busy || {{ $reachable ? 'false' : 'true' }}"
                        @if ($n === $step) aria-current="step" @endif
                        class="press group flex w-full flex-col items-center gap-1.5 rounded-xl py-1 disabled:cursor-not-allowed">
                        <span @class([
                            'flex size-8 items-center justify-center rounded-full text-xs font-bold transition-colors',
                            'bg-primary text-white shadow-sm shadow-primary/30' => $n === $step,
                            'bg-primary-light text-primary' => $done,
                            'bg-slate-100 text-slate-400' => ! $done && $n !== $step,
                        ])>
                            @if ($done)
                                @icon('check', 'mini', 'size-4')
                            @else
                                {{ $n }}
                            @endif
                        </span>
                        <span @class([
                            'hidden text-center text-xs leading-tight font-medium sm:block',
                            'text-navy' => $n === $step,
                            'text-muted' => $n !== $step,
                        ])>{{ $label }}</span>
                    </button>
                </li>
            @endforeach
        </ol>
    </div>

    @if ($seller && $property?->status === PropertyStatus::ACorriger && $property->admin_comment)
        <p class="mb-5 flex items-start gap-2 rounded-2xl border border-warning/30 bg-warning-light px-4 py-3 text-sm text-amber-800" role="status">
            @icon('pencil-square', 'mini', 'mt-0.5 size-4 shrink-0')<span><strong>Corrections demandées :</strong> {{ $property->admin_comment }}</span>
        </p>
    @elseif ($seller && $property?->status === PropertyStatus::Refuse && $property->rejection_reason)
        <p class="mb-5 flex items-start gap-2 rounded-2xl border border-danger/20 bg-danger-light px-4 py-3 text-sm text-danger" role="status">
            @icon('x-circle', 'mini', 'mt-0.5 size-4 shrink-0')<span><strong>Motif du refus :</strong> {{ $property->rejection_reason }}</span>
        </p>
    @elseif ($sellerPublished)
        <p class="mb-5 flex items-start gap-2 rounded-2xl bg-primary-light px-4 py-3 text-sm text-primary" role="status">
            @icon('information-circle', 'mini', 'mt-0.5 size-4 shrink-0')
            <span>Cette annonce est en ligne : vos modifications seront vérifiées par l'équipe {{ config('app.name') }} avant d'être publiées. La version actuelle reste visible en attendant.</span>
        </p>
    @endif

    @if ($contactsFound)
        <p class="mb-5 flex items-start gap-2 rounded-2xl border border-danger/20 bg-danger-light px-4 py-3 text-sm text-danger" role="alert">
            @icon('shield-exclamation', 'mini', 'mt-0.5 size-4 shrink-0')
            <span><strong>Les coordonnées ne sont pas autorisées.</strong> Téléphone, e-mail, WhatsApp et liens seront masqués automatiquement : les clients passent toujours par {{ config('app.name') }}.</span>
        </p>
    @endif

    {{-- ======================= Contenu de l'étape ======================= --}}
    <div wire:key="step-{{ $step }}" class="animate-page-in rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-6">

        {{-- -------------------- 1. Infos générales -------------------- --}}
        @if ($step === 1)
            <div class="space-y-6">
                <x-input label="Titre de l'annonce" wire:model="form.title" placeholder="Ex. Appartement 3 pièces lumineux à Riviera 3" maxlength="150" />

                <fieldset>
                    <legend class="mb-2 text-sm font-medium text-navy">Type de bien</legend>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach (PropertyType::cases() as $case)
                            <label class="press cursor-pointer">
                                <input type="radio" wire:model.live="form.type" value="{{ $case->value }}" class="peer sr-only">
                                <span class="flex h-full flex-col items-center gap-2 rounded-xl border-2 border-line bg-white px-2 py-3 text-center text-sm font-semibold text-muted transition-colors peer-checked:border-primary peer-checked:bg-primary-light peer-checked:text-primary peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20 hover:border-primary/40">
                                    @icon($case->icon(), 'outline', 'size-6')
                                    {{ $case->label() }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('form.type') <p class="mt-1.5 text-sm text-danger">{{ $message }}</p> @enderror
                </fieldset>

                <fieldset>
                    <legend class="mb-2 text-sm font-medium text-navy">Transaction</legend>
                    <div class="inline-grid w-full grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 sm:w-auto">
                        @foreach (TransactionType::cases() as $case)
                            <label class="cursor-pointer">
                                <input type="radio" wire:model.live="form.transaction" value="{{ $case->value }}" class="peer sr-only">
                                <span class="block rounded-lg px-6 py-2.5 text-center text-sm font-semibold text-muted transition peer-checked:bg-white peer-checked:text-primary peer-checked:shadow-sm peer-focus-visible:ring-2 peer-focus-visible:ring-primary/30">
                                    {{ $case->label() }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-1.5" x-data="{ price: $wire.entangle('form.price') }">
                        <label for="price" class="block text-sm font-medium text-navy">Prix</label>
                        <div class="relative">
                            <input id="price" type="text" inputmode="numeric" autocomplete="off"
                                x-model="price"
                                x-on:input="price = $event.target.value.replace(/\D/g, '')"
                                placeholder="150000"
                                @class([
                                    'form-input block h-12 w-full rounded-xl border bg-white pr-16 pl-4 text-base font-semibold text-navy tabular-nums placeholder:font-normal placeholder:text-slate-400 focus:border-primary focus:ring-4 focus:ring-primary/15',
                                    'border-danger' => $errors->has('form.price'),
                                    'border-line' => ! $errors->has('form.price'),
                                ])>
                            <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-4 text-sm font-semibold text-muted">FCFA</span>
                        </div>
                        @error('form.price')
                            <p class="text-sm text-danger">{{ $message }}</p>
                        @else
                            <p class="text-sm text-muted" x-show="price" x-cloak>
                                = <span class="font-semibold text-navy" x-text="new Intl.NumberFormat('fr-FR').format(price || 0)"></span> FCFA
                            </p>
                        @enderror
                    </div>

                    @if ($form->transaction === TransactionType::Location->value)
                        <x-select label="Périodicité" wire:model="form.price_period" :options="PricePeriod::options()" placeholder="Choisir…" />
                    @endif
                </div>
            </div>

        {{-- -------------------- 2. Localisation -------------------- --}}
        @elseif ($step === 2)
            <div class="space-y-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input label="Ville" wire:model="form.city" icon="building-office-2" />
                    <x-select label="Commune" wire:model="form.commune" :options="config('immo.communes')" placeholder="Choisir une commune…" />
                </div>
                <x-input label="Quartier" wire:model="form.quartier" placeholder="Ex. Riviera 3, Angré 8e tranche, Zone 4…" icon="map-pin" />
                <x-input label="Repère / adresse (optionnel)" wire:model="form.address" placeholder="Ex. Derrière la pharmacie Les Oscars" hint="Visible sur l'annonce : évitez le numéro exact du logement." />

                <div class="rounded-2xl border border-dashed border-line p-4"
                    x-data="{
                        locating: false,
                        locate() {
                            if (! navigator.geolocation) { window.toast('Géolocalisation non disponible sur cet appareil.', 'error'); return; }
                            this.locating = true;
                            navigator.geolocation.getCurrentPosition(
                                (pos) => {
                                    $wire.$set('form.latitude', pos.coords.latitude.toFixed(7));
                                    $wire.$set('form.longitude', pos.coords.longitude.toFixed(7));
                                    this.locating = false;
                                    window.toast('Position GPS enregistrée.');
                                },
                                () => { this.locating = false; window.toast('Impossible d\'obtenir la position.', 'error'); },
                                { enableHighAccuracy: true, timeout: 10000 },
                            );
                        },
                    }">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="text-sm font-semibold text-navy">Coordonnées GPS <span class="font-normal text-muted">(optionnel)</span></p>
                            <p class="text-xs text-muted">Pour afficher le bien sur une carte.</p>
                        </div>
                        <x-button variant="outline" size="sm" icon="map-pin" x-on:click="locate()" x-bind:disabled="locating">
                            <span x-text="locating ? 'Localisation…' : 'Ma position actuelle'">Ma position actuelle</span>
                        </x-button>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <x-input label="Latitude" wire:model="form.latitude" inputmode="decimal" placeholder="5.3600000" />
                        <x-input label="Longitude" wire:model="form.longitude" inputmode="decimal" placeholder="-3.9900000" />
                    </div>
                    @if (filled($form->latitude) && filled($form->longitude))
                        <a href="https://www.google.com/maps?q={{ urlencode($form->latitude.','.$form->longitude) }}" target="_blank" rel="noopener"
                            class="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">
                            Vérifier sur Google Maps @icon('arrow-top-right-on-square', 'micro', 'size-4')
                        </a>
                    @endif
                </div>
            </div>

        {{-- -------------------- 3. Caractéristiques -------------------- --}}
        @elseif ($step === 3)
            <div class="space-y-6">
                @if ($hasRooms)
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        @foreach (['bedrooms' => ['Chambres', 'home'], 'bathrooms' => ['Salles de bain', 'beaker'], 'living_rooms' => ['Salons', 'tv']] as $field => [$label, $icon])
                            <div x-data="{ v: $wire.entangle('form.{{ $field }}') }" class="flex items-center justify-between gap-3 rounded-xl border border-line bg-white p-3">
                                <span class="flex items-center gap-2 text-sm font-medium text-navy">
                                    @icon($icon, 'outline', 'size-5 text-muted') {{ $label }}
                                </span>
                                <div class="flex items-center gap-1">
                                    <button type="button" x-on:click="v = Math.max(0, (parseInt(v) || 0) - 1)" class="press flex size-9 items-center justify-center rounded-lg bg-slate-100 text-navy hover:bg-primary-light hover:text-primary" aria-label="Moins de {{ mb_strtolower($label) }}">
                                        @icon('minus', 'mini', 'size-4')
                                    </button>
                                    <span x-text="parseInt(v) || 0" class="w-8 text-center text-base font-bold text-navy tabular-nums" aria-live="polite"></span>
                                    <button type="button" x-on:click="v = Math.min(50, (parseInt(v) || 0) + 1)" class="press flex size-9 items-center justify-center rounded-lg bg-slate-100 text-navy hover:bg-primary-light hover:text-primary" aria-label="Plus de {{ mb_strtolower($label) }}">
                                        @icon('plus', 'mini', 'size-4')
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="rounded-xl bg-primary-light px-4 py-3 text-sm text-primary">
                        Pas de pièces à renseigner pour un {{ mb_strtolower(PropertyType::from($form->type)->label()) }}.
                    </p>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input label="Surface (m²)" type="number" inputmode="numeric" min="1" wire:model="form.surface_m2" icon="arrows-pointing-out" placeholder="Ex. 120" />

                    @if ($form->transaction === TransactionType::Location->value && $hasRooms)
                        <label class="flex cursor-pointer items-center justify-between gap-3 self-end rounded-xl border border-line bg-white px-4 py-3">
                            <span>
                                <span class="block text-sm font-medium text-navy">Meublé</span>
                                <span class="block text-xs text-muted">Logement équipé et prêt à vivre</span>
                            </span>
                            <input type="checkbox" wire:model="form.furnished" class="peer sr-only">
                            <span class="relative h-7 w-12 shrink-0 rounded-full bg-slate-200 transition-colors after:absolute after:top-0.5 after:left-0.5 after:size-6 after:rounded-full after:bg-white after:shadow-sm after:transition-transform peer-checked:bg-primary peer-checked:after:translate-x-5 peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20"></span>
                        </label>
                    @endif
                </div>

                <fieldset>
                    <legend class="mb-2 text-sm font-medium text-navy">Équipements</legend>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                        @foreach (PropertyFeature::cases() as $feature)
                            <label class="press cursor-pointer">
                                <input type="checkbox" wire:model="form.features" value="{{ $feature->value }}" class="peer sr-only">
                                <span class="flex h-full items-center gap-2 rounded-xl border-2 border-line bg-white px-3 py-2.5 text-sm font-medium text-muted transition-colors peer-checked:border-primary peer-checked:bg-primary-light peer-checked:text-primary peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20 hover:border-primary/40">
                                    @icon($feature->icon(), 'outline', 'size-5 shrink-0')
                                    {{ $feature->label() }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('form.features.*') <p class="mt-1.5 text-sm text-danger">{{ $message }}</p> @enderror
                </fieldset>
            </div>

        {{-- -------------------- 4. Médias -------------------- --}}
        @elseif ($step === 4)
            @php
                $images = $this->galleryImages;
                $videos = $this->galleryVideos;
                // Tailles réellement acceptées : limite de l'application ET limite du serveur (php.ini)
                $imageMax = \App\Support\UploadLimit::bytes(config('immo.media.image_max_kb'));
                $videoMax = \App\Support\UploadLimit::bytes($this->videoMaxKb());
                $serverTooLow = \App\Support\UploadLimit::serverIsBelow($this->videoMaxKb());
            @endphp

            <div class="space-y-6" x-data="mediaUploader(@js([
                'imageTypes' => config('immo.media.image_mimes'),
                'videoTypes' => config('immo.media.video_mimes'),
                'imageMaxBytes' => $imageMax,
                'videoMaxBytes' => $videoMax,
                'maxImages' => $this->maxImages(),
                'maxVideos' => $this->maxVideos(),
            ]))">
                {{-- Zone de dépôt --}}
                <label for="media-input"
                    x-on:dragover.prevent="dragging = true"
                    x-on:dragleave.prevent="dragging = false"
                    x-on:drop.prevent="drop($event)"
                    :class="dragging ? 'border-primary bg-primary-light scale-[1.01]' : 'border-line bg-page hover:border-primary/50'"
                    class="flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed px-6 py-10 text-center transition">
                    <span class="mb-3 flex size-14 items-center justify-center rounded-2xl bg-white text-primary shadow-sm">
                        @icon('cloud-arrow-up', 'outline', 'size-7')
                    </span>
                    <span class="font-semibold text-navy">
                        <span class="hidden sm:inline">Glissez vos photos et vidéos ici, ou </span><span class="text-primary">choisissez des fichiers</span>
                    </span>
                    <span class="mt-1 text-xs text-muted">JPG, PNG, WebP ({{ \App\Support\UploadLimit::human($imageMax) }} max) · MP4, MOV ({{ \App\Support\UploadLimit::human($videoMax) }} max)</span>
                    <span class="mt-3 flex gap-2 text-xs font-semibold">
                        <span class="rounded-full bg-white px-2.5 py-1 text-navy shadow-sm">{{ count($images) }} / {{ $this->maxImages() }} photos</span>
                        <span class="rounded-full bg-white px-2.5 py-1 text-navy shadow-sm">{{ count($videos) }} / {{ $this->maxVideos() }} vidéos</span>
                    </span>
                    <input id="media-input" type="file" multiple class="sr-only"
                        accept="{{ implode(',', [...config('immo.media.image_mimes'), ...config('immo.media.video_mimes')]) }}"
                        x-on:change="pick($event)">
                </label>

                @if ($serverTooLow)
                    {{-- Le php.ini du serveur refuse les gros fichiers avant même Laravel --}}
                    <div class="flex items-start gap-3 rounded-xl border border-warning/30 bg-warning-light px-4 py-3 text-sm text-navy" role="status">
                        @icon('exclamation-triangle', 'outline', 'mt-px size-5 shrink-0 text-warning')
                        <p>
                            Le serveur n'accepte que les fichiers de <strong>{{ \App\Support\UploadLimit::human($videoMax) }}</strong> maximum
                            (réglages PHP <code>upload_max_filesize</code> et <code>post_max_size</code>) : la plupart des vidéos seront refusées.
                            Augmentez ces valeurs à <strong>110M</strong> et <strong>120M</strong> (voir deploy/README.md).
                        </p>
                    </div>
                @endif

                @error('media')
                    <p class="rounded-xl bg-danger-light px-4 py-3 text-sm font-medium text-danger">{{ $message }}</p>
                @enderror

                {{-- File d'envoi (progression par fichier) --}}
                <ul x-show="queue.length" x-cloak class="space-y-2" aria-live="polite">
                    <template x-for="item in queue" :key="item.id">
                        <li class="flex items-center gap-3 rounded-xl border border-line bg-white p-2.5">
                            <div class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100 text-muted">
                                <template x-if="item.preview"><img :src="item.preview" alt="" class="size-full object-cover"></template>
                                <template x-if="!item.preview">@icon('film', 'outline', 'size-6')</template>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2 text-sm">
                                    <p class="truncate font-medium text-navy" x-text="item.name"></p>
                                    <p class="shrink-0 text-xs text-muted tabular-nums">
                                        <span x-show="item.status === 'pending'">En attente</span>
                                        <span x-show="item.status === 'uploading'" x-text="item.progress + ' %'"></span>
                                        <span x-show="item.status === 'poster'" class="font-semibold text-primary">Miniature…</span>
                                        <span x-show="item.status === 'error'" class="font-semibold text-danger">Échec</span>
                                    </p>
                                </div>
                                <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-full rounded-full transition-[width] duration-200"
                                        :class="item.status === 'error' ? 'bg-danger' : 'bg-primary'"
                                        :style="`width: ${item.status === 'error' || item.status === 'poster' ? 100 : item.progress}%`"></div>
                                </div>
                                <p class="mt-1 text-xs text-muted" x-text="item.size"></p>
                            </div>
                            <template x-if="item.status === 'error'">
                                <div class="flex shrink-0 gap-1">
                                    <button type="button" x-on:click="retry(item.id)" class="press rounded-lg px-2 py-1 text-xs font-semibold text-primary hover:bg-primary-light">Réessayer</button>
                                    <button type="button" x-on:click="forget(item.id)" class="press rounded-lg p-1 text-muted hover:bg-slate-100" aria-label="Retirer">@icon('x-mark', 'mini', 'size-4')</button>
                                </div>
                            </template>
                        </li>
                    </template>
                </ul>

                {{-- Galerie photos --}}
                <section>
                    <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
                        <h3 class="font-semibold text-navy">Photos <span class="text-sm font-normal text-muted">({{ count($images) }})</span></h3>
                        @if (count($images) > 1)
                            <p class="text-xs text-muted">Faites glisser @icon('arrows-pointing-out', 'micro', 'inline size-3.5') pour réordonner · ★ = couverture</p>
                        @endif
                    </div>

                    @if (count($images))
                        <ul wire:sort="sortImages" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                            @foreach ($images as $image)
                                @php $isCover = $coverKey === $image['key']; @endphp
                                <li wire:key="img-{{ $image['key'] }}" wire:sort:item="{{ $image['key'] }}"
                                    @class([
                                        'group relative aspect-[4/3] overflow-hidden rounded-xl bg-slate-100 shadow-sm ring-2 transition',
                                        'ring-primary' => $isCover,
                                        'ring-transparent' => ! $isCover,
                                    ])>
                                    @if ($image['url'])
                                        <img width="400" height="300" src="{{ $image['url'] }}" alt="{{ $image['name'] }}" loading="lazy" decoding="async" class="pointer-events-none size-full object-cover select-none">
                                    @endif

                                    <div class="absolute inset-x-0 top-0 flex items-start justify-between gap-1 p-1.5">
                                        <div class="flex flex-wrap gap-1">
                                            @if ($isCover)
                                                <span class="rounded-full bg-primary px-2 py-0.5 text-[11px] font-bold text-white shadow">Couverture</span>
                                            @endif
                                            @if ($image['pending'])
                                                <span class="rounded-full bg-white/90 px-2 py-0.5 text-[11px] font-semibold text-navy shadow">Nouveau</span>
                                            @endif
                                        </div>
                                        <span x-sort:handle class="flex size-8 cursor-grab items-center justify-center rounded-lg bg-white/90 text-navy shadow active:cursor-grabbing" title="Déplacer" aria-label="Déplacer la photo">
                                            @icon('arrows-pointing-out', 'mini', 'size-4')
                                        </span>
                                    </div>

                                    <div class="absolute inset-x-0 bottom-0 flex justify-between gap-1 bg-gradient-to-t from-navy/70 to-transparent p-1.5 pt-6">
                                        <button type="button" wire:click="setCover('{{ $image['key'] }}')" wire:sort:ignore @disabled($isCover)
                                            class="press flex size-8 items-center justify-center rounded-lg bg-white/90 shadow {{ $isCover ? 'text-warning' : 'text-navy hover:text-warning' }}"
                                            title="Définir comme couverture" aria-label="Définir comme couverture">
                                            @icon('star', $isCover ? 'solid' : 'outline', 'size-4')
                                        </button>
                                        <button type="button" wire:click="removeImage('{{ $image['key'] }}')" wire:sort:ignore
                                            class="press flex size-8 items-center justify-center rounded-lg bg-white/90 text-danger shadow hover:bg-danger hover:text-white"
                                            title="Retirer" aria-label="Retirer la photo">
                                            @icon('trash', 'outline', 'size-4')
                                        </button>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="rounded-xl bg-page px-4 py-6 text-center text-sm text-muted">Aucune photo pour l'instant. Une photo au minimum est nécessaire pour publier.</p>
                    @endif
                </section>

                {{-- Vidéos --}}
                @if (count($videos))
                    <section>
                        <h3 class="mb-3 font-semibold text-navy">Vidéos <span class="text-sm font-normal text-muted">({{ count($videos) }})</span></h3>
                        <ul wire:sort="sortVideos" class="grid gap-3 sm:grid-cols-2">
                            @foreach ($videos as $video)
                                <li wire:key="vid-{{ $video['key'] }}" wire:sort:item="{{ $video['key'] }}" class="flex items-center gap-3 rounded-xl border border-line bg-white p-2.5">
                                    <span x-sort:handle class="flex size-8 shrink-0 cursor-grab items-center justify-center rounded-lg text-muted hover:bg-slate-100" aria-label="Déplacer la vidéo">
                                        @icon('bars-2', 'mini', 'size-4')
                                    </span>
                                    <video src="{{ $video['url'] }}{{ $video['poster'] ? '' : '#t=0.5' }}" @if ($video['poster']) poster="{{ $video['poster'] }}" preload="none" @else preload="metadata" @endif muted playsinline
                                        class="h-16 w-24 shrink-0 rounded-lg bg-navy object-cover"></video>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium text-navy">{{ $video['name'] }}</p>
                                        <p class="text-xs text-muted">{{ $video['size'] }}@if ($video['pending']) · <span class="font-semibold text-primary">Nouveau</span>@endif</p>
                                    </div>
                                    <button type="button" wire:click="removeVideo('{{ $video['key'] }}')" wire:sort:ignore
                                        class="press flex size-9 shrink-0 items-center justify-center rounded-lg text-danger hover:bg-danger-light" aria-label="Retirer la vidéo">
                                        @icon('trash', 'outline', 'size-5')
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <p class="flex items-start gap-2 rounded-xl bg-page px-4 py-3 text-xs leading-relaxed text-muted">
                    @icon('information-circle', 'mini', 'mt-px size-4 shrink-0 text-primary')
                    Les photos sont compressées en WebP à l'enregistrement. Les miniatures et l'aperçu des vidéos sont générés en arrière-plan.
                </p>
            </div>

        {{-- -------------------- 5. Description & publication -------------------- --}}
        @else
            <div class="space-y-6">
                <x-textarea label="Description" wire:model="form.description" rows="9" :maxlength="10000"
                    placeholder="Décrivez le bien : pièces, état, environnement, conditions (caution, avance, frais d'agence)…" />

                @unless ($seller)
                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-line bg-white px-4 py-3">
                    <span class="flex items-center gap-3">
                        <span class="flex size-10 items-center justify-center rounded-xl bg-warning-light text-warning">@icon('star', 'solid', 'size-5')</span>
                        <span>
                            <span class="block text-sm font-medium text-navy">Mettre en avant</span>
                            <span class="block text-xs text-muted">Affichée en tête de la page d'accueil</span>
                        </span>
                    </span>
                    <input type="checkbox" wire:model="form.is_featured" class="peer sr-only">
                    <span class="relative h-7 w-12 shrink-0 rounded-full bg-slate-200 transition-colors after:absolute after:top-0.5 after:left-0.5 after:size-6 after:rounded-full after:bg-white after:shadow-sm after:transition-transform peer-checked:bg-primary peer-checked:after:translate-x-5 peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20"></span>
                </label>
                @endunless

                @if ($seller)
                    {{-- Aperçu : la carte telle qu'elle apparaîtra sur le site --}}
                    @php $firstImage = $this->galleryImages[0]['url'] ?? null; @endphp
                    <div>
                        <p class="mb-2 text-sm font-semibold text-navy">Voici comment votre annonce apparaîtra</p>
                        <div class="mx-auto max-w-sm overflow-hidden rounded-2xl bg-card shadow-lg ring-1 ring-line/60">
                            <div class="aspect-[4/3] bg-primary-light">
                                @if ($firstImage)
                                    <img src="{{ $firstImage }}" alt="" class="size-full object-cover">
                                @else
                                    <span class="flex size-full items-center justify-center text-sm text-primary/60">Ajoutez au moins une photo</span>
                                @endif
                            </div>
                            <div class="space-y-1 p-4">
                                <p class="text-lg font-extrabold text-primary">
                                    {{ filled($form->price) ? number_format((int) preg_replace('/\D/', '', (string) $form->price), 0, ',', ' ').' FCFA' : '— FCFA' }}
                                    @if ($form->transaction === 'location' && $form->price_period)<span class="text-sm font-medium text-muted">/ {{ $form->price_period }}</span>@endif
                                </p>
                                <p class="font-semibold text-navy">{{ \App\Support\ContactScrubber::scrub($form->title) ?: 'Titre de l\'annonce' }}</p>
                                <p class="flex items-center gap-1 text-sm text-muted">@icon('map-pin', 'mini', 'size-4') {{ collect([$form->commune, $form->quartier])->filter()->join(', ') ?: 'Localisation' }}</p>
                                @if ($hasRooms && $form->bedrooms)
                                    <p class="text-xs text-muted">{{ $form->bedrooms }} ch. · {{ $form->bathrooms }} sdb @if ($form->surface_m2) · {{ $form->surface_m2 }} m² @endif</p>
                                @endif
                            </div>
                        </div>
                        <p class="mt-2 text-center text-xs text-muted">Le nom et les coordonnées du vendeur ne sont jamais affichés : les clients écrivent à {{ config('app.name') }}.</p>
                    </div>
                @endif

                {{-- Récapitulatif --}}
                <div class="rounded-2xl bg-page p-4">
                    <p class="mb-3 text-xs font-semibold tracking-wide text-muted uppercase">Récapitulatif</p>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm sm:grid-cols-3">
                        <div class="col-span-2 sm:col-span-3"><dt class="text-muted">Titre</dt><dd class="font-semibold text-navy">{{ $form->title ?: '—' }}</dd></div>
                        <div><dt class="text-muted">Type</dt><dd class="font-semibold text-navy">{{ $form->type ? PropertyType::from($form->type)->label() : '—' }} · {{ TransactionType::tryFrom($form->transaction)?->label() }}</dd></div>
                        <div>
                            <dt class="text-muted">Prix</dt>
                            <dd class="font-semibold text-primary">
                                @if (filled($form->price))
                                    {{ number_format((int) preg_replace('/\D/', '', (string) $form->price), 0, ',', ' ') }} FCFA{{ $form->price_period && $form->transaction === 'location' ? ' / '.$form->price_period : '' }}
                                @else — @endif
                            </dd>
                        </div>
                        <div><dt class="text-muted">Localisation</dt><dd class="font-semibold text-navy">{{ collect([$form->commune, $form->quartier])->filter()->join(', ') ?: '—' }}</dd></div>
                        <div><dt class="text-muted">Médias</dt><dd class="font-semibold text-navy">{{ count($imageOrder) }} photo(s) · {{ count($videoOrder) }} vidéo(s)</dd></div>
                        @if ($isEdit)
                            <div><dt class="text-muted">Référence</dt><dd class="font-mono font-semibold text-navy">{{ $property->reference }}</dd></div>
                        @endif
                    </dl>
                    @unless ($isEdit)
                        <p class="mt-3 text-xs text-muted">La référence (IMM-xxxx) et l'adresse web de l'annonce seront générées automatiquement.</p>
                    @endunless
                </div>
            </div>
        @endif
    </div>

    {{-- ======================= Journal (admin) ======================= --}}
    @if ($isEdit && ! $seller && $step === $total)
        @php $logs = $property->statusLogs()->with('user:id,name')->take(15)->get(); @endphp
        @if ($logs->isNotEmpty())
            <details class="mt-5 rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-5">
                <summary class="cursor-pointer font-bold text-navy">Journal de l'annonce <span class="text-sm font-normal text-muted">({{ $logs->count() }})</span></summary>
                <ol class="relative mt-4 space-y-4 border-l-2 border-line pl-5">
                    @foreach ($logs as $log)
                        <li class="relative">
                            <span class="absolute top-1 -left-[27px] size-3 rounded-full bg-primary ring-4 ring-white"></span>
                            <p class="text-sm font-semibold text-navy">{{ $log->from_status && $log->from_status !== $log->to_status ? $log->from_status->label().' → ' : '' }}{{ $log->to_status->label() }}</p>
                            @if ($log->comment)<p class="text-sm text-muted">{{ $log->comment }}</p>@endif
                            <p class="text-xs text-slate-400">{{ $log->user?->name ?? 'Système' }} · {{ $log->created_at->translatedFormat('j M Y, H:i') }}</p>
                        </li>
                    @endforeach
                </ol>
            </details>
        @endif
    @endif

    {{-- ======================= Barre d'actions ======================= --}}
    <div class="safe-bottom sticky bottom-0 z-20 -mx-4 mt-5 border-t border-line bg-white/90 px-4 py-3 backdrop-blur-lg sm:mx-0 sm:rounded-2xl sm:border sm:shadow-sm">
        <div class="flex items-center gap-2">
            @if ($step > 1)
                <x-button variant="ghost" icon="arrow-left" wire:click="previous" x-bind:disabled="busy">
                    <span class="hidden sm:inline">Précédent</span>
                </x-button>
            @endif

            <div class="ml-auto flex items-center gap-2">
                <p x-show="busy" x-cloak class="hidden text-xs text-muted sm:block">Envoi des fichiers en cours…</p>

                @if ($step < $total)
                    @if ($isEdit)
                        <x-button variant="outline" wire:click="save('keep')" loading="save" x-bind:disabled="busy">Enregistrer</x-button>
                    @endif
                    <x-button wire:click="next" loading="next" icon-right="arrow-right" x-bind:disabled="busy">Suivant</x-button>
                @elseif ($seller)
                    @if ($sellerPublished)
                        <x-button wire:click="save('keep')" loading="save" icon="paper-airplane" x-bind:disabled="busy">Envoyer les modifications</x-button>
                    @else
                        <x-button variant="outline" wire:click="save('draft')" loading="save" x-bind:disabled="busy">
                            <span class="hidden sm:inline">Enregistrer en</span> brouillon
                        </x-button>
                        <x-button wire:click="save('submit')" loading="save" icon="paper-airplane" x-bind:disabled="busy">Soumettre pour validation</x-button>
                    @endif
                @else
                    @if ($isEdit && $isPublished)
                        <x-button variant="ghost" wire:click="save('draft')" loading="save" x-bind:disabled="busy">
                            <span class="hidden sm:inline">Repasser en</span> brouillon
                        </x-button>
                        <x-button wire:click="save('keep')" loading="save" icon="check" x-bind:disabled="busy">Enregistrer</x-button>
                    @else
                        <x-button variant="outline" wire:click="save('draft')" loading="save" x-bind:disabled="busy">
                            <span class="hidden sm:inline">Enregistrer en</span> brouillon
                        </x-button>
                        <x-button wire:click="save('publish')" loading="save" icon="paper-airplane" x-bind:disabled="busy">Publier</x-button>
                    @endif
                @endif
            </div>
        </div>
    </div>
</div>
