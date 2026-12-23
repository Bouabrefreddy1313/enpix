@php
    $stats = $this->stats;
    $card = 'rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-6';
@endphp

<div class="mx-auto max-w-3xl space-y-5 px-4 pt-4 lg:px-8 lg:pt-8">
    {{-- ======================= En-tête ======================= --}}
    <section class="{{ $card }} flex items-center gap-4">
        <div class="relative" x-data="{ uploading: false, progress: 0 }"
            x-on:livewire-upload-start="uploading = true" x-on:livewire-upload-finish="uploading = false"
            x-on:livewire-upload-error="uploading = false" x-on:livewire-upload-progress="progress = $event.detail.progress">
            <x-avatar :user="$user" class="size-20 text-2xl" />

            <label class="press absolute -right-1 -bottom-1 flex size-9 cursor-pointer items-center justify-center rounded-full bg-primary text-white shadow-md ring-2 ring-white hover:bg-primary-hover" title="Changer la photo">
                @icon('camera', 'mini', 'size-5')
                <span class="sr-only">Changer la photo de profil</span>
                <input type="file" wire:model="avatar" accept="image/jpeg,image/png,image/webp" class="sr-only">
            </label>

            <div x-show="uploading" x-cloak class="absolute inset-0 flex items-center justify-center rounded-full bg-navy/50 text-xs font-bold text-white" x-text="progress + ' %'"></div>
        </div>

        <div class="min-w-0 flex-1">
            <h1 class="truncate text-xl font-bold text-navy">{{ $user->name }}</h1>
            <p class="truncate text-sm text-muted">Membre depuis {{ $user->created_at->translatedFormat('F Y') }}</p>
            @if ($user->avatar)
                <button type="button" wire:click="removeAvatar" wire:confirm="Retirer votre photo de profil ?" class="mt-1 text-xs font-semibold text-muted hover:text-danger">Retirer la photo</button>
            @endif
            @error('avatar') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
        </div>
    </section>

    {{-- ======================= Raccourcis ======================= --}}
    <div class="grid grid-cols-2 gap-3">
        <a href="{{ route('favorites.index') }}" wire:navigate class="press {{ $card }} flex items-center gap-3 hover:shadow-lg">
            <span class="flex size-11 items-center justify-center rounded-xl bg-danger-light text-danger">@icon('heart', 'solid', 'size-6')</span>
            <span><span class="block text-xl font-bold text-navy">{{ $stats['favorites'] }}</span><span class="text-sm text-muted">Favoris</span></span>
        </a>
        <a href="{{ route('conversations.index') }}" wire:navigate class="press {{ $card }} relative flex items-center gap-3 hover:shadow-lg">
            <span class="flex size-11 items-center justify-center rounded-xl bg-primary-light text-primary">@icon('chat-bubble-left-right', 'solid', 'size-6')</span>
            <span><span class="block text-xl font-bold text-navy">{{ $stats['conversations'] }}</span><span class="text-sm text-muted">Conversations</span></span>
            @if ($stats['unread'])
                <span class="absolute top-3 right-3 flex h-5 min-w-5 items-center justify-center rounded-full bg-danger px-1.5 text-[11px] font-bold text-white">{{ $stats['unread'] }}</span>
            @endif
        </a>
    </div>

    {{-- ======================= Informations ======================= --}}
    <section class="{{ $card }}" aria-labelledby="infos-title">
        <h2 id="infos-title" class="mb-4 font-bold text-navy">Mes informations</h2>
        <form wire:submit="save" class="space-y-4">
            <x-input label="Nom complet" wire:model="name" autocomplete="name" icon="user" />
            @unless (config('otp.enabled'))
                <x-input label="Téléphone" type="tel" wire:model="phone" autocomplete="tel" inputmode="tel" icon="phone" />
            @endunless
            <x-input :label="$user->has_password ? 'E-mail' : 'E-mail (facultatif)'" type="email" wire:model="email" autocomplete="email" icon="envelope" />
            <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                @if ($user->has_password)
                    <a href="{{ route('settings.password') }}" class="text-sm font-semibold text-primary hover:underline">Changer mon mot de passe</a>
                @else
                    <span></span>
                @endif
                <x-button type="submit" loading="save" icon="check">Enregistrer</x-button>
            </div>
        </form>

        {{-- Numéro : modification vérifiée par un code envoyé au nouveau numéro (connexion par code activée) --}}
        @if (config('otp.enabled'))
        <div class="mt-5 border-t border-line pt-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-navy">Téléphone</p>
                    <p class="flex items-center gap-1.5 text-sm text-muted">
                        {{ $user->phone ? \App\Support\PhoneNumber::format($user->phone) : 'Aucun numéro' }}
                        @if ($user->phone && $user->phone_verified_at)
                            <span class="inline-flex items-center gap-0.5 text-xs font-semibold text-success">@icon('check-badge', 'mini', 'size-4') vérifié</span>
                        @endif
                    </p>
                </div>
                @if ($phoneStep === '')
                    <x-button variant="outline" size="sm" wire:click="startPhoneChange" icon="pencil-square">{{ $user->phone ? 'Changer de numéro' : 'Ajouter un numéro' }}</x-button>
                @endif
            </div>

            @if ($phoneStep === 'new')
                <form wire:submit="requestPhoneCode" class="mt-3 space-y-3">
                    <x-input label="Nouveau numéro" type="tel" wire:model="newPhone" inputmode="tel" autocomplete="tel-national" placeholder="07 00 00 00 00" icon="phone" />
                    <div class="flex justify-end gap-2">
                        <x-button variant="ghost" wire:click="cancelPhoneChange">Annuler</x-button>
                        <x-button type="submit" loading="requestPhoneCode">Recevoir le code</x-button>
                    </div>
                </form>
            @elseif ($phoneStep === 'code')
                <form wire:submit="confirmPhone" class="mt-3 space-y-3">
                    <p class="text-sm text-muted">Code envoyé au {{ \App\Support\PhoneNumber::format($newPhone) }}.</p>
                    <x-input label="Code à 6 chiffres" wire:model="phoneCode" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="123456" />
                    <div class="flex justify-end gap-2">
                        <x-button variant="ghost" wire:click="cancelPhoneChange">Annuler</x-button>
                        <x-button type="submit" loading="confirmPhone" icon="check">Valider</x-button>
                    </div>
                </form>
            @endif
        </div>

        @endif

        {{-- Mot de passe facultatif (compte créé avec le numéro) --}}
        @unless ($user->has_password)
            <form wire:submit="setPassword" class="mt-5 space-y-3 border-t border-line pt-4">
                <p class="text-sm font-medium text-navy">Définir un mot de passe <span class="font-normal text-muted">(facultatif)</span></p>
                <p class="text-xs text-muted">Vous vous connectez avec un code reçu par SMS. Un mot de passe vous permet aussi de vous connecter sans code.</p>
                <x-input label="Mot de passe" type="password" wire:model="newPassword" autocomplete="new-password" />
                <x-input label="Confirmer le mot de passe" type="password" wire:model="newPassword_confirmation" autocomplete="new-password" />
                <div class="flex justify-end"><x-button type="submit" loading="setPassword" icon="key">Enregistrer le mot de passe</x-button></div>
            </form>
        @endunless
    </section>

    {{-- ======================= Vendeur ======================= --}}
    @if ($user->isSeller())
        @php $sellerProfile = $user->sellerProfile; @endphp
        <section class="{{ $card }}" aria-labelledby="seller-title">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h2 id="seller-title" class="font-bold text-navy">Profil vendeur</h2>
                @if ($sellerProfile?->is_verified)
                    <x-badge variant="success">@icon('check-badge', 'solid', 'size-4') Vendeur vérifié</x-badge>
                @else
                    <x-badge variant="neutral">Vérification en attente</x-badge>
                @endif
            </div>
            <form wire:submit="saveSeller" class="space-y-4">
                <x-select label="Type" wire:model.live="sellerType" :options="\App\Enums\SellerType::options()" />
                @if ($sellerType === 'agence')
                    <x-input label="Nom de l'agence" wire:model="agencyName" icon="building-office-2" />
                @endif
                <x-select label="Commune" wire:model="sellerCommune" :options="config('immo.communes')" placeholder="Choisir…" />
                <x-input label="Numéro WhatsApp" type="tel" wire:model="whatsapp" inputmode="tel" icon="phone"
                    hint="Réservé à l'équipe {{ config('app.name') }}, jamais montré aux clients." />
                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <a href="{{ route('seller.dashboard') }}" wire:navigate class="text-sm font-semibold text-primary hover:underline">Mon espace vendeur</a>
                    <x-button type="submit" loading="saveSeller" icon="check">Enregistrer</x-button>
                </div>
            </form>
        </section>
    @elseif ($user->isClient())
        <a href="{{ route('seller.become') }}" wire:navigate class="press {{ $card }} flex items-center gap-4 hover:shadow-lg">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-primary text-white">@icon('home-modern', 'outline', 'size-6')</span>
            <span class="min-w-0 flex-1">
                <span class="block font-bold text-navy">Publier mon logement à louer</span>
                <span class="block text-sm text-muted">Propriétaire ou agence : déposez vos annonces, nous les vérifions avant publication.</span>
            </span>
            @icon('chevron-right', 'outline', 'size-5 text-muted')
        </a>
    @endif

    {{-- ======================= Favoris récents ======================= --}}
    @if ($this->favorites->isNotEmpty())
        <section aria-labelledby="fav-title">
            <div class="mb-3 flex items-end justify-between">
                <h2 id="fav-title" class="font-bold text-navy">Mes derniers favoris</h2>
                <a href="{{ route('favorites.index') }}" wire:navigate class="text-sm font-semibold text-primary hover:underline">Tout voir</a>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($this->favorites as $property)
                    <x-property-card :property="$property" :favorited="true" :gallery="false" wire:key="pfav-{{ $property->id }}" />
                @endforeach
            </div>
        </section>
    @endif

    {{-- ======================= Notifications ======================= --}}
    {{-- ======================= Vus récemment ======================= --}}
    @if ($this->recentlyViewed->isNotEmpty())
        <section aria-labelledby="recent-profile-title">
            <h2 id="recent-profile-title" class="mb-3 font-bold text-navy">Vus récemment</h2>
            <div class="no-scrollbar -mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-1">
                @foreach ($this->recentlyViewed as $item)
                    <div class="w-64 shrink-0 snap-start" wire:key="rv-{{ $item->id }}">
                        <x-property-card :property="$item" :gallery="false" :favorited="in_array($item->id, $this->favoriteIds ?? [])" class="h-full" />
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <section class="{{ $card }} space-y-5" aria-labelledby="notif-title">
        <h2 id="notif-title" class="font-bold text-navy">Notifications</h2>

        {{-- Push sur cet appareil (même application fermée) — message précis selon la raison --}}
        <div x-data="{
                state: 'loading',
                reason: 'ok',
                async refresh() {
                    this.reason = window.immoPush?.reason() ?? 'no-push';
                    if (this.reason !== 'ok') { this.state = 'unsupported'; return; }
                    if (Notification.permission === 'denied') { this.state = 'denied'; return; }
                    const registration = await navigator.serviceWorker.ready;
                    this.state = (Notification.permission === 'granted' && await registration.pushManager.getSubscription()) ? 'on' : 'off';
                },
                async enable() {
                    this.state = 'loading';
                    const result = await window.immoPush.enable();
                    if (result === 'granted') window.toast?.('Notifications activées sur cet appareil.');
                    await this.refresh();
                },
                async disable() {
                    this.state = 'loading';
                    await window.immoPush.disable();
                    window.toast?.('Notifications désactivées sur cet appareil.', 'info');
                    await this.refresh();
                },
            }" x-init="refresh()" class="flex flex-wrap items-center gap-3 rounded-xl bg-page p-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white text-primary shadow-sm">@icon('device-phone-mobile', 'outline', 'size-5')</span>
            <div class="min-w-0 flex-1 text-sm">
                <p class="font-semibold text-navy">Sur cet appareil</p>
                <p class="text-muted" x-show="state === 'loading'">Vérification…</p>
                <p class="text-muted" x-show="state === 'on'" x-cloak>Activées : vous êtes prévenu même application fermée.</p>
                <p class="text-muted" x-show="state === 'off'" x-cloak>Désactivées : activez-les pour être prévenu même application fermée.</p>
                <p class="text-danger" x-show="state === 'denied'" x-cloak>
                    Vous avez refusé les notifications. Pour les réactiver : <strong>Réglages</strong> du téléphone → <strong>Notifications</strong> → <strong>{{ config('app.name') }}</strong>
                    (ou, dans Chrome, cadenas à gauche de l'adresse → Notifications → Autoriser), puis revenez ici.
                </p>
                <template x-if="state === 'unsupported'">
                    <div class="text-muted">
                        <p x-show="reason === 'ios-install'">
                            Sur iPhone, les notifications ne fonctionnent qu'avec l'application installée :
                            dans <strong>Safari</strong>, touchez <strong>Partager</strong> <span aria-hidden="true">⎋</span> puis <strong>« Sur l'écran d'accueil »</strong>,
                            ouvrez {{ config('app.name') }} depuis la nouvelle icône, puis revenez ici pour les activer.
                        </p>
                        <p x-show="reason === 'ios-update'">Votre iPhone doit être en <strong>iOS 16.4 ou plus récent</strong> : Réglages → Général → Mise à jour logicielle.</p>
                        <p x-show="reason === 'in-app'">Vous êtes dans le navigateur intégré d'une application (WhatsApp, Facebook…). Ouvrez {{ config('app.name') }} dans <strong>Chrome</strong> ou <strong>Safari</strong> pour activer les notifications.</p>
                        <p x-show="reason === 'no-push'">Ce navigateur ne permet pas les notifications push. Utilisez Chrome, Edge, Firefox ou Safari à jour.</p>
                        <p x-show="reason === 'no-vapid'">Les notifications push ne sont pas encore disponibles. Vous recevez tout de même vos alertes dans la cloche 🔔 et par e-mail.</p>
                    </div>
                </template>
            </div>
            <x-button size="sm" icon="bell-alert" x-show="state === 'off'" x-cloak x-on:click="enable()">Activer</x-button>
            <x-button variant="ghost" size="sm" icon="bell-slash" x-show="state === 'on'" x-cloak x-on:click="disable()">Désactiver</x-button>
        </div>

        {{-- Que recevoir ? --}}
        <div class="space-y-1">
            @foreach (array_filter([
                ['notifyMessages', 'chat-bubble-left-right', 'Nouveaux messages', 'Quand l\'équipe '.config('app.name').' vous répond.'],
                $user->isClient() ? ['notifyFollowed', 'user-plus', 'Annonceurs suivis', 'Quand un annonceur que vous suivez publie un logement.'] : null,
                $user->isClient() ? ['notifyZones', 'map-pin', 'Nouveaux biens dans mes zones', 'Dans les communes choisies ci-dessous, ou proches de vos favoris.'] : null,
            ]) as [$model, $icon, $title, $text])
                <label class="flex cursor-pointer items-center gap-3 rounded-xl px-1 py-2.5">
                    <span class="text-primary">@icon($icon, 'outline', 'size-5')</span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold text-navy">{{ $title }}</span>
                        <span class="block text-xs text-muted">{{ $text }}</span>
                    </span>
                    <input type="checkbox" wire:model.live="{{ $model }}" class="peer sr-only">
                    <span class="relative h-7 w-12 shrink-0 rounded-full bg-slate-200 transition-colors after:absolute after:top-0.5 after:left-0.5 after:size-6 after:rounded-full after:bg-white after:shadow-sm after:transition-transform peer-checked:bg-primary peer-checked:after:translate-x-5 peer-focus-visible:ring-4 peer-focus-visible:ring-primary/20" aria-hidden="true"></span>
                </label>
            @endforeach
        </div>

        {{-- Zones surveillées --}}
        @if ($notifyZones && $user->isClient())
            <fieldset class="space-y-3">
                <legend class="text-sm font-semibold text-navy">Mes zones <span class="font-normal text-muted">· {{ count($alertCommunes) }} sélectionnée(s)</span></legend>
                <div class="flex flex-wrap gap-2">
                    @foreach (config('immo.communes') as $commune)
                        <label class="cursor-pointer">
                            <input type="checkbox" wire:model.live="alertCommunes" value="{{ $commune }}" class="peer sr-only">
                            <span class="inline-flex rounded-full border border-line px-3 py-1.5 text-sm text-navy transition peer-checked:border-primary peer-checked:bg-primary peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-primary/30">{{ $commune }}</span>
                        </label>
                    @endforeach
                </div>
                @error('alertCommunes')<p class="text-sm text-danger">{{ $message }}</p>@enderror
            </fieldset>
        @endif

        {{-- Annonceurs suivis (identité jamais affichée) --}}
        @if ($this->follows->isNotEmpty())
            <div class="space-y-2">
                <p class="text-sm font-semibold text-navy">Annonceurs suivis</p>
                @foreach ($this->follows as $follow)
                    <div wire:key="follow-{{ $follow['id'] }}" class="flex items-center gap-3 rounded-xl border border-line px-3 py-2.5">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-light text-primary">@icon('home-modern', 'outline', 'size-5')</span>
                        <div class="min-w-0 flex-1 text-sm">
                            @if ($follow['latest'])
                                <a href="{{ route('properties.show', $follow['latest']) }}" wire:navigate class="block truncate font-semibold text-navy hover:text-primary">Dernière annonce : {{ $follow['latest']->title }}</a>
                            @else
                                <p class="font-semibold text-navy">Annonceur suivi</p>
                            @endif
                            <p class="text-xs text-muted">{{ $follow['count'] }} annonce(s) en ligne · suivi depuis {{ $follow['since']->translatedFormat('j M Y') }}</p>
                        </div>
                        <x-button variant="ghost" size="sm" wire:click="unfollow({{ $follow['id'] }})">Ne plus suivre</x-button>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    {{-- ======================= Session & compte ======================= --}}
    <section class="{{ $card }} space-y-3" aria-label="Compte">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-button type="submit" variant="outline" block icon="arrow-right-start-on-rectangle">Se déconnecter</x-button>
        </form>
        <button type="button" x-on:click="$dispatch('open-modal', 'delete-account')"
            class="w-full rounded-xl py-2 text-sm font-semibold text-danger hover:bg-danger-light">
            Supprimer mon compte
        </button>
    </section>

    <x-modal name="delete-account" title="Supprimer mon compte ?">
        <form wire:submit="deleteAccount" id="delete-account-form" class="space-y-4">
            <p class="text-sm leading-relaxed text-muted">
                Vos conversations, messages, pièces jointes et favoris seront <strong class="text-navy">définitivement supprimés</strong>. Cette action est irréversible.
            </p>
            @if ($user->has_password)
                <x-input label="Confirmez avec votre mot de passe" type="password" wire:model="deletePassword" autocomplete="current-password" />
            @else
                <x-input label="Tapez SUPPRIMER pour confirmer" wire:model="deletePassword" autocomplete="off" />
            @endif
        </form>
        <x-slot:footer>
            <x-button variant="outline" x-on:click="$dispatch('close-modal', 'delete-account')">Annuler</x-button>
            <x-button variant="danger" type="submit" form="delete-account-form" loading="deleteAccount" icon="trash">Supprimer définitivement</x-button>
        </x-slot:footer>
    </x-modal>
</div>
