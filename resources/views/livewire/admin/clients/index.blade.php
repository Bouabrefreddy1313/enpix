@use('App\Livewire\Admin\Clients\Index')

@php
    $clients = $this->clients;
    $palette = ['bg-primary', 'bg-navy', 'bg-sky-500', 'bg-indigo-500', 'bg-emerald-600', 'bg-amber-500', 'bg-rose-500'];
    $activity = function ($client) {
        $last = collect([$client->last_seen_at, $client->conversations_max_last_message_at ? \Illuminate\Support\Carbon::parse($client->conversations_max_last_message_at) : null])->filter()->max();

        return $last ? $last->diffForHumans() : 'Jamais';
    };
@endphp

<div>
    <x-slot:actions>
        {{-- Téléchargement classique (pas de wire:navigate) --}}
        <x-button variant="outline" :href="route('admin.clients.export', array_filter(['q' => $search, 'tri' => $sort !== 'recent' ? $sort : null]))" :navigate="false" icon="arrow-down-tray">
            Exporter en CSV
        </x-button>
    </x-slot:actions>

    <div class="mb-5 flex flex-col gap-2 rounded-2xl bg-card p-3 shadow-sm ring-1 ring-line/60 sm:flex-row sm:p-4">
        <label class="relative flex-1">
            <span class="sr-only">Rechercher un client</span>
            @icon('magnifying-glass', 'outline', 'pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-slate-400')
            <input type="search" wire:model.live.debounce.350ms="search" placeholder="Nom, e-mail ou téléphone…"
                class="form-input h-11 w-full rounded-xl border-line pr-4 pl-11 text-base text-navy placeholder:text-slate-400 focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm">
        </label>
        <select wire:model.live="sort" aria-label="Trier par"
            class="form-select h-11 rounded-xl border-line text-base text-navy focus:border-primary focus:ring-4 focus:ring-primary/15 sm:w-60 sm:text-sm">
            @foreach (Index::SORTS as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <p class="mb-3 text-sm text-muted">
        <span class="font-semibold text-navy">{{ $clients->total() }}</span> client(s){{ $search !== '' ? ' trouvé(s)' : '' }}
        @if ($search !== '') sur {{ $this->totalClients }} @endif
    </p>

    @if ($clients->isEmpty())
        <div class="rounded-2xl bg-card shadow-sm ring-1 ring-line/60">
            <x-empty-state icon="users" :title="$search !== '' ? 'Aucun client trouvé' : 'Aucun client inscrit'"
                :description="$search !== '' ? 'Vérifiez l\'orthographe ou cherchez par numéro.' : 'Les clients apparaîtront ici après leur inscription.'" />
        </div>
    @else
        <div wire:loading.class="opacity-60" wire:target="search,sort,gotoPage,nextPage,previousPage" class="transition-opacity">
            {{-- Desktop --}}
            <div class="hidden overflow-x-auto rounded-2xl bg-card shadow-sm ring-1 ring-line/60 lg:block">
                <table class="w-full min-w-[860px] text-sm">
                    <thead>
                        <tr class="border-b border-line text-left text-xs font-semibold tracking-wide text-muted uppercase">
                            <th class="px-4 py-3">Client</th>
                            <th class="px-3 py-3">Contact</th>
                            <th class="px-3 py-3 text-right">Conversations</th>
                            <th class="px-3 py-3 text-right">Favoris</th>
                            <th class="px-3 py-3">Inscrit le</th>
                            <th class="px-3 py-3">Dernière activité</th>
                            <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($clients as $client)
                            <tr wire:key="client-{{ $client->id }}" class="hover:bg-page/60">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <span class="relative flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white {{ $palette[$client->id % count($palette)] }}">
                                            {{ $client->initials() }}
                                            @if ($client->isOnline()) <span class="absolute -right-0.5 -bottom-0.5 size-3 rounded-full bg-success ring-2 ring-white"></span> @endif
                                        </span>
                                        <span class="font-semibold text-navy">{{ $client->name }}</span>
                                    </div>
                                </td>
                                <td class="px-3 py-3">
                                    @if ($client->phone)
                                        <a href="tel:{{ \App\Support\PhoneNumber::e164($client->phone) }}" class="block font-medium text-primary hover:underline">{{ \App\Support\PhoneNumber::format($client->phone) }}</a>
                                    @endif
                                    <a href="mailto:{{ $client->email }}" class="block text-xs text-muted hover:text-navy">{{ $client->email }}</a>
                                </td>
                                <td class="px-3 py-3 text-right font-semibold tabular-nums">{{ $client->conversations_count }}</td>
                                <td class="px-3 py-3 text-right text-muted tabular-nums">{{ $client->favorites_count }}</td>
                                <td class="px-3 py-3 whitespace-nowrap text-muted">{{ $client->created_at->translatedFormat('j M Y') }}</td>
                                <td class="px-3 py-3 whitespace-nowrap text-muted">{{ $activity($client) }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if ($client->conversations_count)
                                        <x-button variant="ghost" size="sm" :href="route('admin.conversations.index', ['q' => $client->phone ?: $client->email])" icon="chat-bubble-left-right">Messages</x-button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile --}}
            <ul class="space-y-3 lg:hidden">
                @foreach ($clients as $client)
                    <li wire:key="client-card-{{ $client->id }}" class="rounded-2xl bg-card p-4 shadow-sm ring-1 ring-line/60">
                        <div class="flex items-center gap-3">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white {{ $palette[$client->id % count($palette)] }}">{{ $client->initials() }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-semibold text-navy">{{ $client->name }}</p>
                                <p class="truncate text-xs text-muted">{{ $client->email }}</p>
                            </div>
                            @if ($client->phone)
                                <a href="tel:{{ \App\Support\PhoneNumber::e164($client->phone) }}" class="press flex size-10 items-center justify-center rounded-full bg-primary-light text-primary" aria-label="Appeler {{ $client->name }}">
                                    @icon('phone', 'mini', 'size-5')
                                </a>
                            @endif
                        </div>
                        <div class="mt-3 flex items-center justify-between border-t border-line pt-3 text-xs text-muted">
                            <span>{{ $client->conversations_count }} conversation(s) · {{ $client->favorites_count }} favori(s)</span>
                            <span>{{ $activity($client) }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="mt-5">{{ $clients->links() }}</div>
        </div>
    @endif
</div>
