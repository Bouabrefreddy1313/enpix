@php
    $messages = $this->messages->slice($this->hasOlder ? 1 : 0)->values();
    $clientId = $conversation->user_id;
    $closed = ! $conversation->isOpen();
    $palette = ['bg-primary', 'bg-navy', 'bg-sky-500', 'bg-indigo-500', 'bg-emerald-600', 'bg-amber-500', 'bg-rose-500'];
@endphp

<div
    class="flex h-full min-h-0 flex-col"
    x-data="chat(@js([
        'maxBytes' => config('immo.media.attachment_max_kb') * 1024,
        'accept' => config('immo.media.attachment_mimes'),
        'conversationId' => $conversation->id,
        'me' => auth()->id(),
        'myName' => config('app.name'),
        'realtime' => \App\Support\Chat::realtime(),
        'typingTimeout' => config('chat.typing_timeout_ms'),
        'agencyOnline' => true,
    ]))"
    x-on:chat-sent.window="scrollToBottom()"
    x-on:chat-received.window="typingName = null; nearBottom() && scrollToBottom()"
    x-on:attachment-rejected.window="fileName = null; uploading = false"
    data-chat-conversation="{{ $conversation->id }}"
    {!! \App\Support\Chat::pollAttribute('poll', 'chat', 60) !!}
>
    {{-- ============================ En-tête ============================ --}}
    <header class="flex h-16 shrink-0 items-center gap-2 border-b border-line bg-white px-2 sm:px-4">
        <button type="button" x-on:click="panel = 'list'" class="press flex size-10 shrink-0 items-center justify-center rounded-full text-navy hover:bg-slate-100 lg:hidden" aria-label="Retour à la liste">
            @icon('arrow-left', 'outline', 'size-5')
        </button>

        <button type="button" x-on:click="panel = 'info'" class="flex min-w-0 flex-1 items-center gap-3 rounded-xl py-1 pr-2 text-left xl:pointer-events-none">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white {{ $palette[($client?->id ?? 0) % count($palette)] }}">
                {{ $client?->initials() ?? '?' }}
            </span>
            <span class="min-w-0">
                <span class="block truncate text-sm leading-tight font-semibold text-navy">{{ $client?->name ?? 'Client supprimé' }}</span>
                <span class="block truncate text-xs text-muted">
                    <span x-show="typingName" x-cloak class="font-semibold text-primary">écrit…</span>
                    <span x-show="! typingName">
                        @if ($client?->isOnline())
                            <span class="font-semibold text-success">En ligne</span> ·
                        @endif
                        {{ $property?->reference }} · {{ \Illuminate\Support\Str::limit($property?->title, 40) }}
                    </span>
                </span>
            </span>
        </button>

        <button type="button" x-on:click="panel = 'info'" class="press flex size-10 shrink-0 items-center justify-center rounded-full text-navy hover:bg-slate-100 xl:hidden" aria-label="Informations">
            @icon('information-circle', 'outline', 'size-6')
        </button>
    </header>

    {{-- ============================ Fil ============================ --}}
    <div x-ref="scroller" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-3 pb-4 sm:px-6">
        @if ($closed)
            <p class="mx-auto mt-4 flex max-w-md items-center justify-center gap-2 rounded-xl bg-slate-100 px-4 py-2 text-center text-xs font-medium text-muted">
                @icon('lock-closed', 'micro', 'size-4')
                Conversation fermée : le client ne peut plus écrire. Vous pouvez toujours répondre.
            </p>
        @endif

        @include('livewire.conversations.partials.thread', [
            'messages' => $messages,
            'hasOlder' => $this->hasOlder,
            'limit' => $limit,
            'isMine' => fn ($message) => $message->sender_id !== $clientId, // tous les messages de l'agence à droite
            'stickyTop' => 'top-2',
        ])

        @if ($messages->isEmpty())
            <p class="mt-10 text-center text-sm text-muted">Aucun message pour l'instant.</p>
        @endif
    </div>

    {{-- ============================ Saisie ============================ --}}
    <div class="shrink-0 border-t border-line bg-white px-2 py-2 sm:px-4" x-data="{ replies: false }">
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

        {{-- Réponses rapides --}}
        <div x-show="replies" x-cloak x-transition.origin.bottom x-on:click.outside="replies = false"
            class="mb-2 max-h-64 overflow-y-auto rounded-2xl bg-white p-1.5 shadow-lg ring-1 ring-line">
            <p class="px-2.5 pt-1 pb-1.5 text-[11px] font-semibold tracking-wide text-slate-400 uppercase">Réponses rapides</p>
            @forelse ($this->quickReplies as $reply)
                <div class="group flex items-start gap-1 rounded-xl hover:bg-page" wire:key="qr-{{ $reply->id }}">
                    <button type="button" x-on:click="insert(@js($reply->body)); replies = false" class="flex-1 px-2.5 py-2 text-left text-sm text-navy">
                        {{ $reply->body }}
                    </button>
                    <button type="button" wire:click="deleteQuickReply({{ $reply->id }})" wire:confirm="Supprimer cette réponse rapide ?"
                        class="m-1 flex size-7 shrink-0 items-center justify-center rounded-lg text-slate-300 opacity-0 transition group-hover:opacity-100 hover:bg-danger-light hover:text-danger focus:opacity-100"
                        aria-label="Supprimer la réponse rapide">
                        @icon('trash', 'micro', 'size-4')
                    </button>
                </div>
            @empty
                <p class="px-2.5 py-2 text-sm text-muted">Aucune réponse enregistrée.</p>
            @endforelse
            <button type="button" x-show="text.trim().length >= 3" x-on:click="$wire.saveQuickReply(text); replies = false"
                class="mt-1 flex w-full items-center gap-2 rounded-xl border border-dashed border-primary/40 px-2.5 py-2 text-left text-sm font-semibold text-primary hover:bg-primary-light">
                @icon('plus', 'mini', 'size-4') Enregistrer le texte saisi comme réponse rapide
            </button>
        </div>

        <form x-on:submit.prevent="submit()" class="flex items-end gap-1">
            <button type="button" x-on:click="replies = ! replies" :class="replies && 'bg-primary-light text-primary'"
                class="press flex size-11 shrink-0 items-center justify-center rounded-full text-muted hover:bg-slate-100 hover:text-primary" title="Réponses rapides">
                @icon('bolt', 'outline', 'size-6')
                <span class="sr-only">Réponses rapides</span>
            </button>

            @if ($property)
                <button type="button" x-on:click="$dispatch('open-modal', 'property-photos')"
                    class="press flex size-11 shrink-0 items-center justify-center rounded-full text-muted hover:bg-slate-100 hover:text-primary" title="Envoyer des photos du bien">
                    @icon('photo', 'outline', 'size-6')
                    <span class="sr-only">Envoyer des photos du bien</span>
                </button>
            @endif

            <label class="press flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted hover:bg-slate-100 hover:text-primary" title="Joindre une image ou un PDF (10 Mo max)">
                @icon('paper-clip', 'outline', 'size-6')
                <span class="sr-only">Joindre un fichier</span>
                <input type="file" class="sr-only" accept="{{ implode(',', config('immo.media.attachment_mimes')) }}" x-on:change="pickFile($event)">
            </label>

            <label for="admin-chat-input-{{ $conversation->id }}" class="sr-only">Votre réponse</label>
            <textarea id="admin-chat-input-{{ $conversation->id }}" x-ref="input" x-model="text" rows="1" maxlength="2000"
                x-on:input="onInput()" x-on:keydown="onKeydown($event)"
                placeholder="Répondre à {{ \Illuminate\Support\Str::before($client?->name ?? 'client', ' ') }}…" autocomplete="off"
                class="form-textarea max-h-40 min-h-11 flex-1 resize-none rounded-3xl border-line bg-page px-4 py-2.5 text-base leading-snug text-navy placeholder:text-slate-400 focus:border-primary focus:bg-white focus:ring-4 focus:ring-primary/15 sm:text-sm"></textarea>

            <button type="submit" :disabled="! canSend"
                class="press flex size-11 shrink-0 items-center justify-center rounded-full bg-primary text-white shadow-sm transition hover:bg-primary-hover disabled:bg-slate-200 disabled:text-slate-400"
                aria-label="Envoyer">
                @icon('paper-airplane', 'solid', 'size-5')
            </button>
        </form>
    </div>

    {{-- ============================ Photos du bien ============================ --}}
    @if ($property)
        <x-modal name="property-photos" title="Envoyer des photos du bien" max-width="2xl">
            <div x-data="{ selected: [] }" x-on:close-modal.window="selected = []">
                @if (count($this->propertyPhotos))
                    <p class="mb-3 text-sm text-muted">{{ $property->reference }} — sélectionnez jusqu'à {{ \App\Services\MessageService::MAX_PROPERTY_PHOTOS }} photos.</p>
                    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                        @foreach ($this->propertyPhotos as $photo)
                            <label class="press relative block aspect-[4/3] cursor-pointer overflow-hidden rounded-xl bg-slate-100" wire:key="pp-{{ $photo['id'] }}">
                                <input type="checkbox" value="{{ $photo['id'] }}" x-model.number="selected" class="peer sr-only"
                                    :disabled="! selected.includes({{ $photo['id'] }}) && selected.length >= {{ \App\Services\MessageService::MAX_PROPERTY_PHOTOS }}">
                                <img width="400" height="300" src="{{ $photo['thumb'] }}" alt="" loading="lazy" decoding="async" class="size-full object-cover transition peer-checked:scale-95 peer-checked:rounded-lg">
                                <span class="absolute inset-0 rounded-xl ring-4 ring-transparent ring-inset transition peer-checked:ring-primary"></span>
                                <span class="absolute top-1.5 right-1.5 flex size-6 items-center justify-center rounded-full border-2 border-white bg-black/20 text-white transition peer-checked:border-primary peer-checked:bg-primary">
                                    @icon('check', 'micro', 'size-4')
                                </span>
                            </label>
                        @endforeach
                    </div>
                @else
                    <p class="text-sm text-muted">Cette annonce n'a pas encore de photo.</p>
                @endif

                <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <x-button variant="outline" x-on:click="$dispatch('close-modal', 'property-photos')">Annuler</x-button>
                    <x-button icon="paper-airplane" x-bind:disabled="selected.length === 0"
                        x-on:click="$wire.sendPropertyPhotos(selected)" loading="sendPropertyPhotos">
                        Envoyer <span x-show="selected.length" x-text="'(' + selected.length + ')'"></span>
                    </x-button>
                </div>
            </div>
        </x-modal>
    @endif
</div>
