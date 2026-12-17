@php
    $unread = $this->unread;
    $tones = [
        'primary' => 'bg-primary-light text-primary',
        'success' => 'bg-success-light text-success',
        'warning' => 'bg-warning-light text-amber-700',
        'danger' => 'bg-danger-light text-danger',
    ];
@endphp

<div class="relative" wire:poll.visible.30s="refresh" x-data x-on:click.outside="$wire.open && $wire.set('open', false)" x-on:keydown.escape="$wire.open && $wire.set('open', false)">
    <button type="button" wire:click="toggle" aria-haspopup="true" aria-expanded="{{ $open ? 'true' : 'false' }}"
        class="press relative flex size-11 items-center justify-center rounded-full text-navy hover:bg-slate-100"
        aria-label="Notifications{{ $unread ? ' ('.$unread.' non lue'.($unread > 1 ? 's' : '').')' : '' }}">
        @icon('bell', $open ? 'solid' : 'outline', 'size-6')
        @if ($unread > 0)
            <span class="absolute top-1.5 right-1.5 flex min-w-[18px] items-center justify-center rounded-full bg-danger px-1 text-[10px] leading-[18px] font-bold text-white ring-2 ring-white">
                {{ $unread > 99 ? '99+' : $unread }}
            </span>
        @endif
    </button>

    @if ($open)
        <div class="fixed inset-x-3 top-[calc(4rem+env(safe-area-inset-top))] z-[60] mt-1 overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-line sm:absolute sm:inset-x-auto sm:top-auto sm:right-0 sm:w-96 animate-toast-in"
            role="menu" aria-label="Notifications">
            <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
                <p class="font-bold text-navy">Notifications</p>
                @if ($unread > 0)
                    <button type="button" wire:click="markAllAsRead" class="text-xs font-semibold text-primary hover:underline">Tout marquer comme lu</button>
                @endif
            </div>

            <ul class="max-h-[60vh] divide-y divide-line overflow-y-auto overscroll-contain">
                @forelse ($this->items as $notification)
                    @php $data = $notification->data; @endphp
                    <li>
                        <a href="{{ route('notifications.open', $notification->id) }}" role="menuitem"
                            @class(['flex gap-3 px-4 py-3 transition-colors hover:bg-page', 'bg-primary-light/40' => ! $notification->read_at])>
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl {{ $tones[$data['tone'] ?? 'primary'] ?? $tones['primary'] }}">
                                @icon($data['icon'] ?? 'bell', 'outline', 'size-5')
                            </span>
                            <span class="min-w-0 flex-1">
                                <span @class(['block text-sm leading-snug text-navy', 'font-bold' => ! $notification->read_at, 'font-medium' => $notification->read_at])>{{ $data['title'] ?? 'Notification' }}</span>
                                <span class="mt-0.5 line-clamp-2 block text-xs leading-snug text-muted">{{ $data['body'] ?? '' }}</span>
                                <span class="mt-1 block text-[11px] text-slate-400">{{ $notification->created_at->diffForHumans() }}</span>
                            </span>
                            @unless ($notification->read_at)
                                <span class="mt-1.5 size-2 shrink-0 rounded-full bg-primary" aria-label="Non lue"></span>
                            @endunless
                        </a>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-muted">
                        @icon('bell-slash', 'outline', 'mx-auto mb-2 size-8 text-slate-300')
                        Aucune notification pour le moment.
                    </li>
                @endforelse
            </ul>
        </div>
    @endif
</div>
