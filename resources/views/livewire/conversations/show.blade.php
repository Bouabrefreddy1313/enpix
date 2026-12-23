@use('App\Enums\MessageType')
@use('App\Livewire\Conversations\Show')

@php
    $me = auth()->id();
    $messages = $this->messages->slice($this->hasOlder ? 1 : 0)->values(); // retire le message "témoin" (+1)
    $propertyUrl = $property && ! $property->trashed() && $property->isPubliclyVisible() ? route('properties.show', $property) : null;
    $thumb = $property?->coverUrl('thumb');
    $canReply = auth()->user()->can('reply', $conversation);
    // Interlocuteur : toujours l'agence EnPix (jamais le vendeur ni le client)
    $isSupport = $property === null && $conversation->property_id === null;

@endphp

<div
    x-data="chat(@js([
        'maxBytes' => config('immo.media.attachment_max_kb') * 1024,
        'accept' => config('immo.media.attachment_mimes'),
        'conversationId' => $conversation->id,
        'me' => auth()->id(),
        'myName' => auth()->user()->isAdmin() ? config('app.name') : \Illuminate\Support\Str::before(auth()->user()->name, ' '),
        'realtime' => \App\Support\Chat::realtime(),
        'typingTimeout' => config('chat.typing_timeout_ms'),
        'agencyOnline' => $agencyOnline,
        'draft' => $draft,
    ]))"
    x-on:chat-sent.window="scrollToBottom()"
    x-on:chat-received.window="typingName = null; nearBottom() && scrollToBottom()"
    x-on:attachment-rejected.window="fileName = null; uploading = false"
    data-chat-conversation="{{ $conversation->id }}"
    {!! \App\Support\Chat::pollAttribute('poll', 'chat', 60) !!}
    class="mx-auto max-w-3xl"
>
    {{-- ============================ EN-TÊTE ============================ --}}
    <header class="safe-top fixed inset-x-0 top-0 z-40 border-b border-line bg-white/95 backdrop-blur-lg lg:top-16">
        <div class="mx-auto flex h-16 max-w-3xl items-center gap-2 px-2 sm:px-4">
            <a href="{{ route('conversations.index') }}" wire:navigate class="press flex size-10 shrink-0 items-center justify-center rounded-full text-navy hover:bg-slate-100" aria-label="Retour aux messages">
                @icon('arrow-left', 'outline', 'size-5')
            </a>

            <a @if ($propertyUrl) href="{{ $propertyUrl }}" wire:navigate @endif class="flex min-w-0 flex-1 items-center gap-3 rounded-xl py-1 pr-2 {{ $propertyUrl ? 'press hover:bg-page' : '' }}">
                <span class="size-10 shrink-0 overflow-hidden rounded-lg bg-primary-light">
                    @if ($isSupport)
                        <img width="40" height="40" src="/icons/icon-192.png" alt="" class="size-full object-cover">
                    @elseif ($thumb)
                        <img width="400" height="300" src="{{ $thumb }}" alt="" class="size-full object-cover">
                    @else
                        <span class="flex size-full items-center justify-center text-primary/50">@icon('home-modern', 'outline', 'size-5')</span>
                    @endif
                </span>
                <span class="min-w-0">
                    @if ($isSupport)
                        <span class="block truncate text-sm leading-tight font-semibold text-navy">{{ config('app.name') }}</span>
                        <span class="block truncate text-xs font-semibold text-primary">Équipe {{ config('app.name') }}</span>
                    @else
                        <span class="block truncate text-sm leading-tight font-semibold text-navy">{{ $property?->title ?? 'Annonce supprimée' }}</span>
                        <span class="block truncate text-xs font-semibold text-primary">{{ config('app.name') }} · {{ $property?->formatted_price }}</span>
                    @endif
                </span>
            </a>

            {{-- "En ligne" : activité récente d'un admin, ou admin présent dans la discussion (canal de présence) --}}
            <div class="flex shrink-0 items-center gap-1.5 pr-1 text-xs text-muted" title="Agence {{ config('app.name') }}" aria-live="polite">
                <span class="size-2.5 rounded-full ring-2 ring-white transition-colors" :class="agencyAvailable ? 'bg-success' : 'bg-slate-300'"></span>
                <span x-show="typingName" x-cloak class="font-semibold text-primary">écrit…</span>
                <span x-show="! typingName">
                    <span class="hidden sm:inline">Agence </span><span x-text="agencyAvailable ? 'en ligne' : 'hors ligne'">{{ $agencyOnline ? 'en ligne' : 'hors ligne' }}</span>
                </span>
            </div>
        </div>
    </header>

    {{-- ============================ FIL ============================ --}}
    <div class="px-3 pt-[calc(4.75rem+env(safe-area-inset-top))] pb-36 sm:px-4 lg:pt-20">

        {{-- Carte du bien épinglée (ou présentation de l'agence pour le support) --}}
        @if ($isSupport)
        <div class="mb-4 flex items-center gap-3 rounded-2xl bg-card p-3 shadow-sm ring-1 ring-line/60">
            <img width="48" height="48" src="/icons/icon-192.png" alt="" class="size-12 rounded-xl">
            <p class="text-sm text-muted">Vous échangez avec l'équipe <strong class="text-navy">{{ config('app.name') }}</strong> : questions, visites, corrections de vos annonces…</p>
        </div>
        @else
        <div class="mb-4 flex items-center gap-3 rounded-2xl bg-card p-2.5 shadow-sm ring-1 ring-line/60">
            <span class="size-16 shrink-0 overflow-hidden rounded-xl bg-primary-light">
                @if ($thumb)<img width="400" height="300" src="{{ $thumb }}" alt="" class="size-full object-cover">@endif
            </span>
            <div class="min-w-0 flex-1">
                <p class="flex items-center gap-1 text-[11px] font-semibold tracking-wide text-muted uppercase">
                    @icon('paper-clip', 'micro', 'size-3.5') Bien concerné · {{ $property?->reference }}
                </p>
                <p class="truncate text-sm font-semibold text-navy">{{ $property?->title ?? 'Annonce supprimée' }}</p>
                <p class="truncate text-xs text-muted">{{ $property?->formatted_price }} @if ($property) · {{ $property->commune }} @endif</p>
            </div>
            @if ($propertyUrl)
                <x-button variant="outline" size="sm" :href="$propertyUrl">Voir</x-button>
            @else
                <x-badge variant="neutral">Hors ligne</x-badge>
            @endif
        </div>

        @endif

        @include('livewire.conversations.partials.thread', [
            'messages' => $messages,
            'hasOlder' => $this->hasOlder,
            'limit' => $limit,
            'isMine' => fn ($message) => $message->sender_id === $me,
            'stickyTop' => 'top-[calc(4.5rem+env(safe-area-inset-top))] lg:top-36',
        ])

        {{-- Accueil automatique du premier échange (logement EnPix) : rappel des tarifs de visite --}}
        @if ($this->isFirstMessage && ! auth()->user()->isAdmin() && $property?->offre_visite_reduite)
            <div class="mx-auto mt-4 max-w-md rounded-2xl bg-primary-light px-4 py-3 text-sm text-navy ring-1 ring-primary/20" role="note">
                <p class="font-semibold">Bonjour 👋 Bienvenue chez EnPix.</p>
                <p class="mt-1 text-muted">Visite de ce logement : {{ \App\Support\Offre::fcfa(\App\Support\Offre::visitePremiere()) }} pour la première maison, puis {{ \App\Support\Offre::fcfa(\App\Support\Offre::visiteSuivante()) }} par maison suivante. Dites-nous quand vous êtes disponible.</p>
            </div>
        @endif

        {{-- Messages rapides (premier message) --}}
        @if ($canReply && $this->isFirstMessage && ! auth()->user()->isSeller())
            <div x-show="pending.length === 0" class="mt-6 text-center">
                <p class="mb-2 text-xs font-semibold tracking-wide text-muted uppercase">Questions fréquentes</p>
                <div class="flex flex-wrap justify-center gap-2">
                    @foreach (config('location.quick_replies') as $reply)
                        <button type="button" x-on:click="submit(@js($reply))"
                            class="press rounded-full border border-primary/30 bg-white px-3.5 py-2 text-sm font-semibold text-primary shadow-sm hover:bg-primary-light">
                            {{ $reply }}
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    {{-- ============================ SAISIE ============================ --}}
    <div class="safe-bottom fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white/95 backdrop-blur-lg">
        <div class="mx-auto max-w-3xl px-2 py-2 sm:px-4">
            @if ($canReply)
                {{-- Pièce jointe en cours --}}
                <div x-show="fileName" x-cloak class="mb-2 flex items-center gap-3 rounded-xl bg-page px-3 py-2">
                    @icon('paper-clip', 'outline', 'size-5 shrink-0 text-primary')
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-navy" x-text="fileName"></p>
                        <div x-show="uploading" class="mt-1 h-1 overflow-hidden rounded-full bg-primary-light">
                            <div class="h-full rounded-full bg-primary transition-[width]" :style="`width: ${progress}%`"></div>
                        </div>
                        <p x-show="! uploading" class="text-xs text-success">Prêt à envoyer</p>
                    </div>
                    <button type="button" x-on:click="clearFile()" class="press flex size-8 items-center justify-center rounded-full text-muted hover:bg-white" aria-label="Retirer la pièce jointe">
                        @icon('x-mark', 'mini', 'size-4')
                    </button>
                </div>

                <form x-on:submit.prevent="submit()" class="flex items-end gap-1.5">
                    <label class="press flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted hover:bg-slate-100 hover:text-primary" title="Joindre une image ou un PDF (10 Mo max)">
                        @icon('paper-clip', 'outline', 'size-6')
                        <span class="sr-only">Joindre un fichier</span>
                        <input type="file" class="sr-only" accept="{{ implode(',', config('immo.media.attachment_mimes')) }}" x-on:change="pickFile($event)">
                    </label>

                    <label for="chat-input" class="sr-only">Votre message</label>
                    <textarea id="chat-input" x-ref="input" x-model="text" rows="1" maxlength="2000"
                        x-on:input="onInput()" x-on:keydown="onKeydown($event)"
                        placeholder="Écrire un message…" enterkeyhint="send" autocomplete="off"
                        class="form-textarea max-h-40 min-h-11 flex-1 resize-none rounded-3xl border-line bg-page px-4 py-2.5 text-base leading-snug text-navy placeholder:text-slate-400 focus:border-primary focus:bg-white focus:ring-4 focus:ring-primary/15"></textarea>

                    <button type="submit" :disabled="! canSend"
                        class="press flex size-11 shrink-0 items-center justify-center rounded-full bg-primary text-white shadow-sm transition hover:bg-primary-hover disabled:bg-slate-200 disabled:text-slate-400"
                        aria-label="Envoyer">
                        @icon('paper-airplane', 'solid', 'size-5')
                    </button>
                </form>
            @else
                <p class="flex items-center justify-center gap-2 py-3 text-sm text-muted">
                    @icon('lock-closed', 'mini', 'size-4')
                    Cette discussion est fermée.
                </p>
            @endif
        </div>
    </div>
</div>
