@use('App\Enums\PropertyStatus')
@use('App\Support\PhoneNumber')

@php
    $palette = ['bg-primary', 'bg-navy', 'bg-sky-500', 'bg-indigo-500', 'bg-emerald-600', 'bg-amber-500', 'bg-rose-500'];
    $firstName = \Illuminate\Support\Str::before($client?->name ?? '', ' ');
    $whatsapp = $client?->phone
        ? 'https://wa.me/'.preg_replace('/\D/', '', $client->phone).'?text='.rawurlencode("Bonjour {$firstName}, c'est l'agence ".config('app.name').' au sujet de l\'annonce '.($property?->reference ?? '').'.')
        : null;
    $card = 'rounded-2xl bg-white p-4 ring-1 ring-line/70';
    $label = 'mb-2 text-[11px] font-semibold tracking-wide text-slate-400 uppercase';
@endphp

<div class="flex h-full min-h-0 flex-col bg-page xl:bg-white">
    <header class="flex h-16 shrink-0 items-center gap-2 border-b border-line bg-white px-2 sm:px-4">
        <button type="button" x-on:click="panel = 'chat'" class="press flex size-10 items-center justify-center rounded-full text-navy hover:bg-slate-100 xl:hidden" aria-label="Retour à la discussion">
            @icon('arrow-left', 'outline', 'size-5')
        </button>
        <h2 class="font-bold text-navy">Informations</h2>
    </header>

    <div class="min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain p-3 xl:space-y-0 xl:divide-y xl:divide-line xl:p-0">

        {{-- ======================= Client ======================= --}}
        <section class="{{ $card }} xl:rounded-none xl:ring-0" aria-label="Client">
            <div class="flex items-center gap-3">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-full text-base font-bold text-white {{ $palette[($client?->id ?? 0) % count($palette)] }}">
                    {{ $client?->initials() ?? '?' }}
                </span>
                <div class="min-w-0">
                    <p class="truncate font-bold text-navy">{{ $client?->name ?? 'Client supprimé' }}</p>
                    <p class="text-xs text-muted">
                        @if ($client?->isOnline())
                            <span class="font-semibold text-success">En ligne</span>
                        @elseif ($client?->last_seen_at)
                            Vu {{ $client->last_seen_at->diffForHumans() }}
                        @endif
                    </p>
                </div>
            </div>

            @if ($client)
                <dl class="mt-4 space-y-2.5 text-sm">
                    @if ($client->phone)
                        <div class="flex items-center gap-2">
                            <dt class="sr-only">Téléphone</dt>
                            @icon('phone', 'mini', 'size-4 shrink-0 text-muted')
                            <dd class="min-w-0 flex-1"><a href="tel:{{ PhoneNumber::e164($client->phone) }}" class="font-semibold text-primary hover:underline">{{ PhoneNumber::format($client->phone) }}</a></dd>
                        </div>
                    @endif
                    <div class="flex items-center gap-2">
                        <dt class="sr-only">E-mail</dt>
                        @icon('envelope', 'mini', 'size-4 shrink-0 text-muted')
                        <dd class="min-w-0 flex-1 truncate"><a href="mailto:{{ $client->email }}" class="text-navy hover:text-primary hover:underline">{{ $client->email }}</a></dd>
                    </div>
                    <div class="flex items-center gap-2 text-muted">
                        <dt class="sr-only">Inscription</dt>
                        @icon('calendar', 'mini', 'size-4 shrink-0')
                        <dd>Client depuis le {{ $client->created_at->translatedFormat('j F Y') }}</dd>
                    </div>
                </dl>

                <div class="mt-4 grid grid-cols-2 gap-2">
                    @if ($client->phone)
                        <x-button variant="outline" size="sm" :href="'tel:'.PhoneNumber::e164($client->phone)" :navigate="false" icon="phone">Appeler</x-button>
                    @endif
                    @if ($whatsapp)
                        <a href="{{ $whatsapp }}" target="_blank" rel="noopener"
                            class="press inline-flex h-9 items-center justify-center gap-1.5 rounded-xl bg-[#25D366] px-3.5 text-sm font-semibold text-white shadow-sm hover:brightness-105">
                            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.04 2a9.9 9.9 0 0 0-8.45 15.06L2 22l5.07-1.55A9.9 9.9 0 1 0 12.04 2Zm5.79 14.06c-.24.68-1.42 1.31-1.96 1.36-.5.05-1.13.07-1.82-.11a16.6 16.6 0 0 1-1.65-.61c-2.9-1.25-4.79-4.17-4.93-4.36-.15-.2-1.18-1.57-1.18-3s.75-2.13 1.02-2.42c.26-.29.58-.36.77-.36h.55c.18 0 .42-.07.65.5.24.58.82 2 .89 2.14.07.15.12.32.02.51-.1.2-.15.32-.29.5-.15.17-.31.38-.44.51-.15.15-.3.3-.13.6.17.29.76 1.25 1.63 2.03 1.12 1 2.07 1.31 2.36 1.46.29.15.46.12.63-.07.17-.2.73-.85.92-1.15.2-.29.39-.24.65-.14.27.1 1.7.8 1.99.95.29.15.48.22.55.34.07.12.07.7-.17 1.38Z"/></svg>
                            WhatsApp
                        </a>
                    @endif
                </div>
            @endif
        </section>

        {{-- ======================= Vendeur (admin uniquement) ======================= --}}
        @php
            $sellerToShow = $isSellerThread ? $client : $seller;
            $sellerProfile = $sellerToShow?->sellerProfile;
        @endphp
        @if ($sellerToShow && $sellerProfile)
            <section class="{{ $card }} xl:rounded-none xl:ring-0" aria-label="Vendeur">
                <p class="{{ $label }}">{{ $isSellerThread ? 'Profil vendeur' : 'Vendeur du bien · visible par vous uniquement' }}</p>
                <p class="flex flex-wrap items-center gap-2 font-semibold text-navy">
                    {{ $sellerProfile->displayName() }}
                    @if ($sellerProfile->is_verified)
                        <x-badge variant="success" size="sm">@icon('check-badge', 'solid', 'size-3.5') Vérifié</x-badge>
                    @endif
                    @if ($sellerProfile->isSuspended())
                        <x-badge variant="danger" size="sm">Suspendu</x-badge>
                    @endif
                </p>
                <p class="text-xs text-muted">{{ $sellerProfile->type->label() }}{{ $sellerProfile->commune ? ' · '.$sellerProfile->commune : '' }}</p>

                @unless ($isSellerThread)
                    <dl class="mt-3 space-y-2 text-sm">
                        @if ($sellerToShow->phone)
                            <div class="flex items-center gap-2">@icon('phone', 'mini', 'size-4 text-muted')
                                <dd><a href="tel:{{ PhoneNumber::e164($sellerToShow->phone) }}" class="font-semibold text-primary hover:underline">{{ PhoneNumber::format($sellerToShow->phone) }}</a></dd></div>
                        @endif
                        @if ($sellerProfile->whatsapp)
                            <div class="flex items-center gap-2">@icon('chat-bubble-oval-left', 'mini', 'size-4 text-[#25D366]')
                                <dd><a href="https://wa.me/{{ preg_replace('/\D/', '', $sellerProfile->whatsapp) }}" target="_blank" rel="noopener" class="font-semibold text-primary hover:underline">{{ PhoneNumber::format($sellerProfile->whatsapp) }}</a></dd></div>
                        @endif
                    </dl>

                    <form method="POST" action="{{ route('admin.conversations.contact-seller', $property) }}" class="mt-3">
                        @csrf
                        <x-button type="submit" variant="outline" size="sm" block icon="chat-bubble-left-right">Contacter le vendeur à propos de ce bien</x-button>
                    </form>
                @else
                    @if ($sellerProfile->whatsapp)
                        <p class="mt-2 text-sm"><a href="https://wa.me/{{ preg_replace('/\D/', '', $sellerProfile->whatsapp) }}" target="_blank" rel="noopener" class="font-semibold text-primary hover:underline">WhatsApp : {{ PhoneNumber::format($sellerProfile->whatsapp) }}</a></p>
                    @endif
                    <x-button variant="ghost" size="sm" class="mt-2" :href="route('admin.sellers.index', ['q' => $sellerToShow->email])" icon="building-storefront">Fiche vendeur</x-button>
                @endunless
            </section>
        @endif

        {{-- ======================= Note interne ======================= --}}
        <section class="{{ $card }} xl:rounded-none xl:ring-0" aria-label="Note interne">
            <div class="mb-2 flex items-center justify-between gap-2">
                <p class="{{ $label }} mb-0! flex items-center gap-1">@icon('lock-closed', 'micro', 'size-3.5') Note interne</p>
                <span wire:loading wire:target="note" class="text-[11px] text-muted">Enregistrement…</span>
                @if ($noteSavedAt)
                    <span wire:loading.remove wire:target="note" class="text-[11px] text-success">Enregistrée à {{ $noteSavedAt }}</span>
                @endif
            </div>
            <textarea wire:model.blur="note" rows="3" maxlength="5000" placeholder="Visible uniquement par l'agence : budget, disponibilités, remarques…"
                class="form-textarea block w-full rounded-xl border-line bg-warning-light/40 px-3 py-2 text-sm text-navy placeholder:text-slate-400 focus:border-primary focus:bg-white focus:ring-4 focus:ring-primary/15"></textarea>
            @error('note') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
        </section>

        {{-- ======================= Bien ======================= --}}
        @if ($property)
            <section class="{{ $card }} xl:rounded-none xl:ring-0" aria-label="Bien concerné">
                <p class="{{ $label }}">Bien concerné</p>
                <div class="flex gap-3">
                    <span class="size-16 shrink-0 overflow-hidden rounded-xl bg-primary-light">
                        @if ($thumb = $property->coverUrl('thumb'))
                            <img width="400" height="300" src="{{ $thumb }}" alt="" class="size-full object-cover">
                        @endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="font-mono text-xs font-semibold text-muted">{{ $property->reference }}</p>
                        <p class="line-clamp-2 text-sm leading-snug font-semibold text-navy">{{ $property->title }}</p>
                        <p class="mt-0.5 text-sm font-bold text-primary">{{ $property->formatted_price }}</p>
                    </div>
                </div>

                @if ($property->trashed())
                    <p class="mt-3 rounded-lg bg-slate-100 px-3 py-2 text-xs text-muted">Annonce supprimée (dans la corbeille).</p>
                @else
                    <label class="mt-3 block">
                        <span class="mb-1 block text-xs font-medium text-muted">Statut de l'annonce</span>
                        <select wire:model.live="propertyStatus"
                            class="form-select h-10 w-full rounded-xl border-line text-sm font-semibold text-navy focus:border-primary focus:ring-4 focus:ring-primary/15">
                            @foreach (PropertyStatus::cases() as $status)
                                <option value="{{ $status->value }}">{{ $status->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="mt-3 flex gap-2">
                        @if ($property->isPubliclyVisible())
                            <x-button variant="ghost" size="sm" :href="route('properties.show', $property)" :navigate="false" target="_blank" rel="noopener" icon="eye">Voir</x-button>
                        @endif
                        <x-button variant="ghost" size="sm" :href="route('admin.properties.edit', $property)" icon="pencil-square">Modifier</x-button>
                    </div>
                @endif
            </section>
        @endif

        {{-- ======================= Autres conversations ======================= --}}
        @if ($this->otherConversations->isNotEmpty())
            <section class="{{ $card }} xl:rounded-none xl:ring-0" aria-label="Autres conversations du client">
                <p class="{{ $label }}">Ses autres conversations ({{ $this->otherConversations->count() }})</p>
                <ul class="space-y-1">
                    @foreach ($this->otherConversations as $other)
                        <li>
                            <a href="{{ route('admin.conversations.index', ['c' => $other->id]) }}" wire:navigate
                                class="flex items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-page">
                                <span class="min-w-0 truncate"><span class="font-mono text-xs font-semibold text-muted">{{ $other->property?->reference }}</span> {{ $other->property?->title }}</span>
                                @if ($other->admin_unread_count)
                                    <span class="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-primary px-1.5 text-[11px] font-bold text-white">{{ $other->admin_unread_count }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- ======================= Actions ======================= --}}
        <section class="{{ $card }} space-y-2 xl:rounded-none xl:ring-0" aria-label="Actions">
            @if ($conversation->isOpen())
                <x-button variant="outline" block size="sm" wire:click="close" loading="close" icon="lock-closed">Marquer comme fermée</x-button>
            @else
                <x-button variant="outline" block size="sm" wire:click="reopen" loading="reopen" icon="lock-open">Rouvrir la conversation</x-button>
            @endif
            <x-button variant="ghost" block size="sm" wire:click="markUnread" loading="markUnread" icon="envelope">Marquer non lue</x-button>
            <p class="pt-1 text-center text-[11px] text-muted">Conversation ouverte le {{ $conversation->created_at->translatedFormat('j M Y à H:i') }}</p>
        </section>
    </div>
</div>
