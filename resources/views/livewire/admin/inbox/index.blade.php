@use('App\Livewire\Admin\Inbox\Chat')
@use('App\Livewire\Admin\Inbox\Details')
@use('App\Livewire\Admin\Inbox\Index')

@php
    $conversations = $this->conversations;
    $current = $this->current;
    $counts = $this->counts;
    $palette = ['bg-primary', 'bg-navy', 'bg-sky-500', 'bg-indigo-500', 'bg-emerald-600', 'bg-amber-500', 'bg-rose-500'];
@endphp

{{--
    Disposition :
      - mobile  : un panneau à la fois (liste → chat → infos), qui glissent horizontalement
      - lg      : liste + chat ; les infos s'ouvrent par-dessus
      - xl      : 3 colonnes
--}}
<div
    x-data="{ panel: @js($current ? 'chat' : 'list') }"
    x-on:conversation-marked-unread.window="panel = 'list'"
    :data-panel="panel"
    class="group relative flex h-[calc(100dvh-4rem-env(safe-area-inset-top))] overflow-hidden bg-page"
>
    {{-- ============================ 1. LISTE ============================ --}}
    <section
        class="absolute inset-0 z-10 flex min-h-0 flex-col bg-white transition-transform duration-300 ease-out group-data-[panel=chat]:-translate-x-full group-data-[panel=info]:-translate-x-full lg:static lg:z-auto lg:w-80 lg:shrink-0 lg:translate-x-0! lg:border-r lg:border-line xl:w-96"
        aria-label="Conversations"
        {!! \App\Support\Chat::pollAttribute('refreshList', 'badges') !!}
    >
        <div class="space-y-3 border-b border-line p-3 sm:p-4">
            <div class="flex items-center justify-between gap-2">
                <h1 class="text-lg font-bold text-navy">Messages</h1>

                {{-- Notifications du navigateur --}}
                <div x-data="{ state: window.immoNotifications?.permission() ?? 'denied' }" x-show="window.immoNotifications?.supported() && state === 'default'" x-cloak>
                    <button type="button" x-on:click="state = await window.immoNotifications.request()"
                        class="press inline-flex items-center gap-1.5 rounded-full bg-primary-light px-3 py-1.5 text-xs font-semibold text-primary hover:bg-primary hover:text-white">
                        @icon('bell-alert', 'micro', 'size-4') Activer les notifications
                    </button>
                </div>
            </div>

            {{-- Deux circuits séparés : clients et vendeurs (jamais mélangés) --}}
            @php $unreadByType = $this->unreadByType; @endphp
            <div class="grid grid-cols-2 border-b border-line" role="tablist" aria-label="Type de conversations">
                @foreach (\App\Enums\ConversationType::cases() as $circuit)
                    <button type="button" role="tab" wire:click="$set('type', '{{ $circuit->value }}')" aria-selected="{{ $type === $circuit->value ? 'true' : 'false' }}"
                        @class([
                            'relative flex items-center justify-center gap-1.5 pb-2.5 text-sm font-bold transition',
                            'text-primary' => $type === $circuit->value,
                            'text-muted hover:text-navy' => $type !== $circuit->value,
                        ])>
                        @icon($circuit === \App\Enums\ConversationType::ClientAdmin ? 'users' : 'building-storefront', 'outline', 'size-4')
                        {{ $circuit->label() }}
                        @if ($unreadByType[$circuit->value] ?? 0)
                            <span class="rounded-full bg-danger px-1.5 text-[10px] leading-4 text-white">{{ $unreadByType[$circuit->value] }}</span>
                        @endif
                        @if ($type === $circuit->value)
                            <span class="absolute inset-x-4 -bottom-px h-0.5 rounded-full bg-primary"></span>
                        @endif
                    </button>
                @endforeach
            </div>

            <label class="relative block">
                <span class="sr-only">Rechercher</span>
                @icon('magnifying-glass', 'outline', 'pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-slate-400')
                <input type="search" wire:model.live.debounce.350ms="search" placeholder="{{ $type === 'vendeur_admin' ? 'Vendeur, téléphone, référence…' : 'Client, téléphone, référence…' }}"
                    class="form-input h-10 w-full rounded-xl border-transparent bg-slate-100 pr-3 pl-10 text-base text-navy placeholder:text-slate-400 focus:border-primary focus:bg-white focus:ring-4 focus:ring-primary/15 sm:text-sm">
            </label>

            <div class="grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1" role="tablist">
                @foreach (Index::TABS as $key => $label)
                    <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        @class([
                            'flex items-center justify-center gap-1 rounded-lg py-1.5 text-xs font-semibold transition',
                            'bg-white text-primary shadow-sm' => $tab === $key,
                            'text-muted hover:text-navy' => $tab !== $key,
                        ])>
                        {{ $label }}
                        @if ($counts[$key])
                            <span @class(['rounded-full px-1.5 text-[10px] leading-4', 'bg-danger text-white' => $key === 'non-lues', 'bg-slate-200 text-muted' => $key !== 'non-lues'])>{{ $counts[$key] }}</span>
                        @endif
                    </button>
                @endforeach
            </div>

            @if (count($this->propertyOptions) > 1)
                <select wire:model.live="property" aria-label="Filtrer par bien"
                    class="form-select h-10 w-full rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
                    <option value="">Tous les biens</option>
                    @foreach ($this->propertyOptions as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </select>
            @endif
        </div>

        <ul class="min-h-0 flex-1 divide-y divide-line overflow-y-auto overscroll-contain" wire:loading.class="opacity-60" wire:target="search,tab,property">
            @forelse ($conversations as $conversation)
                @php
                    $client = $conversation->client;
                    $last = $conversation->latestMessage;
                    $unread = $conversation->admin_unread_count;
                    $isActive = $current?->id === $conversation->id;
                    $preview = match (true) {
                        $last === null => 'Nouvelle conversation',
                        filled($last->body) => $last->body,
                        $last->type === \App\Enums\MessageType::Image => '📷 Photo',
                        default => '📎 Fichier',
                    };
                @endphp
                <li wire:key="inbox-{{ $conversation->id }}">
                    <button type="button" wire:click="select({{ $conversation->id }})" x-on:click="panel = 'chat'"
                        @class([
                            'flex w-full items-start gap-3 px-3 py-3 text-left transition-colors sm:px-4',
                            'bg-primary-light/70' => $isActive,
                            'hover:bg-page' => ! $isActive,
                        ])
                        @if ($isActive) aria-current="true" @endif>
                        <span class="relative shrink-0">
                            <span class="flex size-11 items-center justify-center rounded-full text-sm font-bold text-white {{ $palette[($client?->id ?? 0) % count($palette)] }}">
                                {{ $client?->initials() ?? '?' }}
                            </span>
                            @if ($client?->isOnline())
                                <span class="absolute right-0 bottom-0 size-3 rounded-full bg-success ring-2 ring-white" title="En ligne"></span>
                            @endif
                        </span>

                        <span class="min-w-0 flex-1">
                            <span class="flex items-baseline justify-between gap-2">
                                <span @class(['truncate text-sm text-navy', 'font-bold' => $unread, 'font-semibold' => ! $unread])>{{ $client?->name ?? ($type === 'vendeur_admin' ? 'Vendeur supprimé' : 'Client supprimé') }}</span>
                                <time @class(['shrink-0 text-[11px]', 'font-semibold text-primary' => $unread, 'text-muted' => ! $unread])>
                                    {{ ($conversation->last_message_at ?? $conversation->created_at)->diffForHumans(short: true) }}
                                </time>
                            </span>

                            <span class="mt-0.5 flex items-center gap-1.5 text-xs text-muted">
                                @if ($thumb = $conversation->property?->coverUrl('thumb'))
                                    <img width="400" height="300" src="{{ $thumb }}" alt="" class="size-4 rounded object-cover">
                                @endif
                                @if ($conversation->property)
                                    <span class="truncate"><span class="font-mono font-semibold">{{ $conversation->property->reference }}</span> · {{ $conversation->property->title }}</span>
                                @else
                                    <span class="truncate font-semibold">Support vendeur</span>
                                @endif
                            </span>

                            <span class="mt-1 flex items-center justify-between gap-2">
                                <span @class(['truncate text-sm', 'font-medium text-navy' => $unread, 'text-muted' => ! $unread])>
                                    @if ($last && $last->sender_id !== $conversation->user_id)<span class="text-muted">Vous : </span>@endif{{ \Illuminate\Support\Str::limit($preview, 70) }}
                                </span>
                                @if (! $conversation->isOpen())
                                    @icon('lock-closed', 'micro', 'size-4 shrink-0 text-slate-400')
                                @elseif ($unread)
                                    <span class="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-primary px-1.5 text-[11px] font-bold text-white">{{ $unread > 99 ? '99+' : $unread }}</span>
                                @endif
                            </span>
                        </span>
                    </button>
                </li>
            @empty
                <li>
                    <x-empty-state icon="chat-bubble-left-right"
                        :title="$search !== '' || $property !== '' ? 'Aucun résultat' : ($tab === 'non-lues' ? 'Tout est lu 🎉' : 'Aucune conversation')"
                        :description="$search !== '' ? 'Essayez un autre nom, numéro ou référence.' : 'Les messages des clients apparaîtront ici.'" />
                </li>
            @endforelse

            @if ($this->total > $conversations->count())
                <li class="p-3">
                    <x-button variant="ghost" block size="sm" wire:click="loadMore" loading="loadMore">Afficher plus</x-button>
                </li>
            @endif
        </ul>
    </section>

    {{-- ============================ 2. CHAT ============================ --}}
    <section class="absolute inset-0 z-20 flex min-h-0 min-w-0 translate-x-full flex-col bg-page transition-transform duration-300 ease-out group-data-[panel=chat]:translate-x-0 group-data-[panel=info]:-translate-x-full lg:static lg:z-auto lg:flex-1 lg:translate-x-0!"
        aria-label="Discussion">
        @if ($current)
            @livewire(Chat::class, ['conversation' => $current], key('chat-'.$current->id))
        @else
            <div class="flex h-full flex-col items-center justify-center p-6">
                <button type="button" x-on:click="panel = 'list'" class="press absolute top-3 left-3 flex size-10 items-center justify-center rounded-full text-navy hover:bg-white lg:hidden" aria-label="Retour à la liste">
                    @icon('arrow-left', 'outline', 'size-5')
                </button>
                <x-empty-state icon="chat-bubble-left-right" title="Sélectionnez une conversation"
                    description="Choisissez une discussion dans la liste pour répondre au client." />
            </div>
        @endif
    </section>

    {{-- ============================ 3. INFOS ============================ --}}
    <div x-show="panel === 'info'" x-cloak x-transition.opacity x-on:click="panel = 'chat'"
        class="absolute inset-0 z-20 hidden bg-navy/30 lg:block xl:hidden" aria-hidden="true"></div>

    <aside class="absolute inset-0 z-30 flex min-h-0 translate-x-full flex-col bg-white transition-transform duration-300 ease-out group-data-[panel=info]:translate-x-0 lg:left-auto lg:w-96 lg:border-l lg:border-line lg:shadow-2xl xl:static xl:z-auto xl:w-80 xl:shrink-0 xl:translate-x-0! xl:shadow-none 2xl:w-96"
        aria-label="Informations">
        @if ($current)
            @livewire(Details::class, ['conversation' => $current, 'lazy' => true], key('details-'.$current->id))
        @endif
    </aside>
</div>
