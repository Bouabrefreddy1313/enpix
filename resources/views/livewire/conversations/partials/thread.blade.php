@use('App\Enums\MessageType')
{{--
    Fil de messages partagé (chat client et boîte de réception admin).
    Variables :
      $messages   Collection (du plus ancien au plus récent, sans le message témoin)
      $hasOlder   bool   — des messages plus anciens existent
      $limit      int    — pour la clé du déclencheur de chargement
      $isMine     callable(Message): bool — bulle à droite (bleue)
      $stickyTop  string — classes "top-…" des séparateurs de date collants
--}}
@php
    $dayLabel = function (\Carbon\CarbonInterface $date): string {
        return match (true) {
            $date->isToday() => "Aujourd'hui",
            $date->isYesterday() => 'Hier',
            $date->isSameYear(now()) => $date->translatedFormat('j M'),
            default => $date->translatedFormat('j M Y'),
        };
    };

    $check = '<svg class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 8.5 3 3 7-7"/></svg>';
    $doubleCheck = '<svg class="size-4" viewBox="0 0 20 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m1.5 8.5 3 3 7-7M8.5 11.5l7-7"/></svg>';
@endphp

{{-- Anciens messages --}}
@if ($hasOlder)
    <div x-intersect.margin.200px="loadOlder()" class="flex justify-center py-3" wire:key="older-{{ $limit }}">
        <span class="inline-flex items-center gap-2 rounded-full bg-white px-3 py-1.5 text-xs font-medium text-muted shadow-sm">
            <svg class="size-3.5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
            Messages précédents…
        </span>
    </div>
@elseif ($messages->isNotEmpty())
    <p class="py-3 text-center text-xs text-muted">Début de la discussion</p>
@endif

{{-- Messages --}}
<div role="log" aria-live="polite" aria-label="Messages">
    @php $prev = null; @endphp
    @foreach ($messages as $message)
        @php
            $mine = $isMine($message);
            $newDay = ! $prev || ! $prev->created_at->isSameDay($message->created_at);
            $grouped = ! $newDay && $prev->sender_id === $message->sender_id && $prev->created_at->diffInMinutes($message->created_at) < 5;
            $media = $message->attachment();
            $prev = $message;
        @endphp

        @if ($newDay)
            <div class="sticky z-10 my-3 flex justify-center {{ $stickyTop }}" wire:key="day-{{ $message->created_at->toDateString() }}">
                <span class="rounded-full bg-white/90 px-3 py-1 text-xs font-semibold text-muted shadow-sm backdrop-blur-sm">{{ $dayLabel($message->created_at) }}</span>
            </div>
        @endif

        <div wire:key="msg-{{ $message->id }}" @class(['flex', 'justify-end' => $mine, 'justify-start' => ! $mine, 'mt-0.5' => $grouped, 'mt-3' => ! $grouped])>
            <div @class([
                'max-w-[82%] rounded-2xl px-3 py-2 shadow-sm sm:max-w-[70%]',
                'bg-primary text-white' => $mine,
                'bg-white text-navy ring-1 ring-line/60' => ! $mine,
                'rounded-br-md' => $mine && ! $grouped,
                'rounded-bl-md' => ! $mine && ! $grouped,
            ])>
                @if ($media)
                    @if ($message->type === MessageType::Image)
                        <a href="{{ $message->attachmentUrl() }}" target="_blank" rel="noopener" class="-mx-1 -mt-0.5 mb-1 block overflow-hidden rounded-xl">
                            <img src="{{ $message->attachmentUrl('thumb') }}" alt="{{ $media->name }}" loading="lazy" decoding="async" class="max-h-72 w-full object-cover">
                        </a>
                    @else
                        <a href="{{ $message->attachmentUrl() }}" target="_blank" rel="noopener"
                            @class(['mb-1 flex items-center gap-2.5 rounded-xl p-2', 'bg-white/15 hover:bg-white/25' => $mine, 'bg-page hover:bg-primary-light' => ! $mine])>
                            <span @class(['flex size-9 shrink-0 items-center justify-center rounded-lg', 'bg-white/20' => $mine, 'bg-danger-light text-danger' => ! $mine])>
                                @icon('document-text', 'outline', 'size-5')
                            </span>
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-semibold">{{ $media->name }}</span>
                                <span @class(['block text-xs', 'text-white/75' => $mine, 'text-muted' => ! $mine])>{{ strtoupper(pathinfo($media->file_name, PATHINFO_EXTENSION)) }} · {{ $media->human_readable_size }}</span>
                            </span>
                        </a>
                    @endif
                @endif

                @if (filled($message->body))
                    <p class="text-[15px] leading-snug break-words whitespace-pre-line">{{ $message->body }}</p>
                @endif

                <p @class(['mt-0.5 flex items-center justify-end gap-1 text-[11px] leading-none', 'text-white/75' => $mine, 'text-muted' => ! $mine])>
                    <time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->format('H:i') }}</time>
                    @if ($mine)
                        @if ($message->read_at)
                            <span class="text-sky-200" title="Lu {{ $message->read_at->diffForHumans() }}" aria-label="Lu">{!! $doubleCheck !!}</span>
                        @else
                            <span title="Envoyé" aria-label="Envoyé">{!! $check !!}</span>
                        @endif
                    @endif
                </p>
            </div>
        </div>
    @endforeach

    {{-- Envois en cours (optimistes) --}}
    <template x-for="item in pending" :key="item.id">
        <div class="mt-3 flex justify-end">
            <div class="max-w-[82%] rounded-2xl rounded-br-md bg-primary px-3 py-2 text-white shadow-sm transition-opacity sm:max-w-[70%]"
                :class="item.failed ? 'opacity-100 ring-2 ring-danger' : 'opacity-60'">
                <p x-show="item.file" class="mb-1 flex items-center gap-1.5 text-sm font-semibold">@icon('paper-clip', 'micro', 'size-4') <span x-text="item.file"></span></p>
                <p x-show="item.body" x-text="item.body" class="text-[15px] leading-snug break-words whitespace-pre-line"></p>
                <p class="mt-0.5 flex items-center justify-end gap-1 text-[11px] leading-none text-white/75">
                    <span x-text="item.time"></span>
                    <span x-show="! item.failed">@icon('clock', 'micro', 'size-3.5')</span>
                </p>
            </div>
        </div>
    </template>
    {{-- "En train d'écrire…" (whisper sur le canal de présence) --}}
    <div x-show="typingName" x-cloak x-transition.opacity class="mt-3 flex justify-start">
        <div class="flex items-center gap-1 rounded-2xl rounded-bl-md bg-white px-4 py-3 shadow-sm ring-1 ring-line/60">
            <span class="size-2 animate-bounce rounded-full bg-slate-400 [animation-delay:-0.3s]"></span>
            <span class="size-2 animate-bounce rounded-full bg-slate-400 [animation-delay:-0.15s]"></span>
            <span class="size-2 animate-bounce rounded-full bg-slate-400"></span>
            <span class="sr-only" x-text="typingName + ' est en train d\'écrire'"></span>
        </div>
    </div>

    <template x-for="item in pending.filter(p => p.failed)" :key="'f-' + item.id">
        <p class="mt-1 text-right text-xs text-danger">
            Échec de l'envoi —
            <button type="button" x-on:click="retry(item.id)" class="font-semibold underline">Réessayer</button> ·
            <button type="button" x-on:click="discard(item.id)" class="underline">Annuler</button>
        </p>
    </template>
</div>

