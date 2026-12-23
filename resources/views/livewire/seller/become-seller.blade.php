<div class="mx-auto max-w-xl px-4 py-6 lg:py-10">
    <div class="mb-6 space-y-2 text-center">
        <span class="mx-auto flex size-16 items-center justify-center rounded-2xl bg-primary-light text-primary">@icon('home-modern', 'outline', 'size-8')</span>
        <h1 class="text-2xl font-extrabold text-navy">Publier mon logement à louer</h1>
        <p class="text-sm text-muted">Complétez votre profil vendeur. Vos annonces seront vérifiées par l'équipe {{ config('app.name') }} avant d'être mises en ligne.</p>
    </div>

    <form wire:submit="save" class="space-y-5 rounded-2xl bg-card p-5 shadow-sm ring-1 ring-line/60 sm:p-6" novalidate>
        <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Type de vendeur">
            @foreach ($sellerTypes as $value => $label)
                <label @class([
                    'press flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-3 text-sm font-semibold transition',
                    'border-primary bg-primary-light text-primary' => $seller_type === $value,
                    'border-line text-navy hover:border-primary/40' => $seller_type !== $value,
                ])>
                    <input type="radio" wire:model.live="seller_type" value="{{ $value }}" class="sr-only">
                    @icon($value === 'agence' ? 'building-office-2' : 'user', 'outline', 'size-5 shrink-0')
                    {{ $label }}
                </label>
            @endforeach
        </div>

        @if ($seller_type === 'agence')
            <x-input label="Nom de l'agence" wire:model="agency_name" icon="building-office-2" autocomplete="organization" />
        @endif

        <x-select label="Commune" wire:model="commune" :options="$communes" placeholder="Choisir…" />

        <x-input label="Numéro WhatsApp" type="tel" wire:model="whatsapp" icon="phone" inputmode="tel" placeholder="07 00 00 00 00"
            hint="Réservé à l'équipe {{ config('app.name') }} : il n'est jamais montré aux clients." />

        <p class="flex items-start gap-2 rounded-xl bg-page px-4 py-3 text-xs leading-relaxed text-muted">
            @icon('shield-check', 'mini', 'mt-px size-4 shrink-0 text-primary')
            Les clients n'ont jamais accès à vos coordonnées : ils écrivent à {{ config('app.name') }}, qui vous recontacte.
            Votre compte devient un compte vendeur (vos conversations de client ne seront plus affichées).
        </p>

        <x-button type="submit" block size="lg" loading="save" icon="check">Activer mon espace vendeur</x-button>
    </form>
</div>
