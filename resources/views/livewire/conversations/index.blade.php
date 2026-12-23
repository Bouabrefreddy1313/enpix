@php
    $conversations = $this->conversations;
    $me = auth()->id();
    $isSeller = auth()->user()->isSeller();
@endphp

<div class="mx-auto max-w-3xl px-4 pt-4 lg:px-8 lg:pt-8" {!! \App\Support\Chat::pollAttribute('refreshList', 'badges') !!}>
    <div class="mb-4 flex items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-navy">Messages</h1>
            <p class="text-sm text-muted">{{ $isSeller ? 'Vos échanges avec l\'équipe '.config('app.name').' (support et vos annonces).' : 'Vos échanges avec l\'agence, bien par bien.' }}</p>
        </div>
        @if ($isSeller)
            <form method="POST" action="{{ route('seller.contact') }}">
                @csrf
                <x-button type="submit" size="sm" icon="pencil-square">Écrire à {{ config('app.name') }}</x-button>
            </form>
        @endif
    </div>

    <x-push-prompt class="mb-4" />

    @if ($conversations->isEmpty())
        <div class="rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
            @if ($isSeller)
                <x-empty-state icon="chat-bubble-left-right" title="Aucune discussion"
                    description="Une question, une visite à organiser, une correction ? Écrivez à l'équipe {{ config('app.name') }}." />
            @else
                <x-empty-state icon="chat-bubble-left-right" title="Aucune discussion"
                    description="Parcourez les annonces et touchez « Discuter » pour poser vos questions sur un logement.">
                    <x-button :href="route('properties.index')" icon="magnifying-glass">Parcourir les annonces</x-button>
                </x-empty-state>
            @endif
        </div>
    @else
        <ul class="divide-y divide-line overflow-hidden rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
            @foreach ($conversations as $conversation)
                @php
                    $property = $conversation->property;
                    $last = $conversation->latestMessage;
                    $unread = $conversation->client_unread_count;
                    $thumb = $property?->coverUrl('thumb');

                    $preview = match (true) {
                        $last === null => 'Nouvelle discussion',
                        filled($last->body) => $last->body,
                        $last->type === \App\Enums\MessageType::Image => '📷 Photo',
                        default => '📎 Fichier',
                    };
                @endphp
                <li wire:key="conversation-{{ $conversation->id }}">
                    <a href="{{ route('conversations.show', $conversation) }}" wire:navigate
                        class="press flex items-center gap-3 px-3 py-3 transition-colors hover:bg-page sm:px-4">
                        <div class="relative size-14 shrink-0 overflow-hidden rounded-xl bg-primary-light">
                            @if (! $conversation->property_id)
                                <img width="56" height="56" src="/icons/icon-192.png" alt="" class="size-full object-cover">
                            @elseif ($thumb)
                                <img width="400" height="300" src="{{ $thumb }}" alt="" loading="lazy" decoding="async" class="size-full object-cover">
                            @else
                                <span class="flex size-full items-center justify-center text-primary/50">@icon('home-modern', 'outline', 'size-6')</span>
                            @endif
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex items-baseline justify-between gap-2">
                                <p @class(['truncate text-sm text-navy', 'font-bold' => $unread, 'font-semibold' => ! $unread])>
                                    {{ $conversation->property_id ? ($property?->title ?? 'Annonce supprimée') : 'Équipe '.config('app.name') }}
                                </p>
                                <time datetime="{{ ($conversation->last_message_at ?? $conversation->created_at)->toIso8601String() }}"
                                    @class(['shrink-0 text-xs', 'font-semibold text-primary' => $unread, 'text-muted' => ! $unread])>
                                    {{ ($conversation->last_message_at ?? $conversation->created_at)->diffForHumans(short: true) }}
                                </time>
                            </div>
                            <div class="mt-0.5 flex items-center justify-between gap-2">
                                <p @class(['truncate text-sm', 'font-medium text-navy' => $unread, 'text-muted' => ! $unread])>
                                    @if ($last && $last->sender_id === $me)
                                        <span class="text-muted">Vous : </span>
                                    @endif
                                    {{ \Illuminate\Support\Str::limit($preview, 80) }}
                                </p>
                                @if ($unread)
                                    <span class="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-primary px-1.5 text-[11px] font-bold text-white"
                                        aria-label="{{ $unread }} message(s) non lu(s)">{{ $unread > 99 ? '99+' : $unread }}</span>
                                @endif
                            </div>
                            @if ($property)
                                <p class="mt-0.5 truncate text-xs text-slate-400">{{ $property->reference }} · {{ $property->commune }}</p>
                            @endif
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
