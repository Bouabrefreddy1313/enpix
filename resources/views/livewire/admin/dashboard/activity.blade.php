@php
    $n = fn ($v) => number_format((float) $v, 0, ',', ' ');
    $card = 'rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60 sm:p-5';
@endphp
<div>
    <div class="grid gap-4 lg:grid-cols-3 xl:gap-6">
        <section class="{{ $card }}" aria-labelledby="activity-messages">
            <div class="mb-3 flex items-center justify-between">
                <h2 id="activity-messages" class="font-bold text-navy">Derniers messages</h2>
                <a href="{{ route('admin.conversations.index') }}" wire:navigate class="text-sm font-semibold text-primary hover:underline">Boîte de réception</a>
            </div>
            <ul class="space-y-1">
                @forelse ($this->latestMessages as $message)
                    <li>
                        <a href="{{ route('admin.conversations.index', ['c' => $message->conversation_id]) }}" wire:navigate class="block rounded-xl px-2 py-2 hover:bg-page">
                            <span class="flex items-baseline justify-between gap-2">
                                <span class="truncate text-sm font-semibold text-navy">{{ $message->sender?->name }}</span>
                                <time class="shrink-0 text-[11px] text-muted">{{ $message->created_at->diffForHumans(short: true) }}</time>
                            </span>
                            <span class="block truncate text-sm text-muted">{{ $message->body ?: '📎 Pièce jointe' }}</span>
                            <span class="block truncate text-[11px] text-slate-400">{{ $message->conversation?->property?->reference }}</span>
                        </a>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-muted">Aucun message.</li>
                @endforelse
            </ul>
        </section>

        <section class="{{ $card }}" aria-labelledby="activity-clients">
            <div class="mb-3 flex items-center justify-between">
                <h2 id="activity-clients" class="font-bold text-navy">Dernières inscriptions</h2>
                <a href="{{ route('admin.clients.index') }}" wire:navigate class="text-sm font-semibold text-primary hover:underline">Clients</a>
            </div>
            <ul class="space-y-1">
                @forelse ($this->latestClients as $client)
                    <li class="flex items-center gap-3 rounded-xl px-2 py-2">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-light text-xs font-bold text-primary">{{ $client->initials() }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold text-navy">{{ $client->name }}</span>
                            <span class="block truncate text-xs text-muted">{{ \App\Support\PhoneNumber::format($client->phone) }}</span>
                        </span>
                        <time class="shrink-0 text-[11px] text-muted">{{ $client->created_at->diffForHumans(short: true) }}</time>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-muted">Aucun client inscrit.</li>
                @endforelse
            </ul>
        </section>

        <section class="{{ $card }}" aria-labelledby="activity-properties">
            <div class="mb-3 flex items-center justify-between">
                <h2 id="activity-properties" class="font-bold text-navy">Dernières annonces</h2>
                <a href="{{ route('admin.properties.create') }}" wire:navigate class="text-sm font-semibold text-primary hover:underline">+ Nouvelle</a>
            </div>
            <ul class="space-y-1">
                @forelse ($this->latestProperties as $property)
                    <li>
                        <a href="{{ route('admin.properties.edit', $property) }}" wire:navigate class="flex items-center gap-3 rounded-xl px-2 py-2 hover:bg-page">
                            <span class="size-10 shrink-0 overflow-hidden rounded-lg bg-primary-light">
                                @if ($thumb = $property->coverUrl('thumb')) <img width="400" height="300" src="{{ $thumb }}" alt="" loading="lazy" decoding="async" class="size-full object-cover"> @endif
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-navy">{{ $property->title }}</span>
                                <span class="block truncate text-xs text-muted">{{ $property->reference }} · {{ $property->formatted_price }}</span>
                            </span>
                            <x-badge :variant="$property->status->badge()" size="sm">{{ $property->status->label() }}</x-badge>
                        </a>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-muted">Aucune annonce.</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
