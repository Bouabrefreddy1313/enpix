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
            <x-input label="Téléphone" type="tel" wire:model="phone" autocomplete="tel" inputmode="tel" icon="phone" />
            <x-input label="E-mail" type="email" wire:model="email" autocomplete="email" icon="envelope" />
            <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                <a href="{{ route('settings.password') }}" class="text-sm font-semibold text-primary hover:underline">Changer mon mot de passe</a>
                <x-button type="submit" loading="save" icon="check">Enregistrer</x-button>
            </div>
        </form>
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
                <span class="block font-bold text-navy">Je veux publier un bien</span>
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
    <x-push-prompt message="Recevez une notification quand l'agence vous répond ou qu'un bien proche de vos favoris est publié." />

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
            <x-input label="Confirmez avec votre mot de passe" type="password" wire:model="deletePassword" autocomplete="current-password" />
        </form>
        <x-slot:footer>
            <x-button variant="outline" x-on:click="$dispatch('close-modal', 'delete-account')">Annuler</x-button>
            <x-button variant="danger" type="submit" form="delete-account-form" loading="deleteAccount" icon="trash">Supprimer définitivement</x-button>
        </x-slot:footer>
    </x-modal>
</div>
