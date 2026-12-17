{{--
    Encart "Activer les notifications" (Web Push) — visible seulement si le navigateur
    le permet et que l'utilisateur n'a encore ni accepté ni refusé.
--}}
@props(['message' => 'Soyez prévenu dès que l\'agence vous répond, même application fermée.'])

<div x-data="{ state: window.immoNotifications?.permission() ?? 'denied', busy: false }"
    x-show="window.immoNotifications?.supported() && state === 'default'" x-cloak
    {{ $attributes->merge(['class' => 'flex items-center gap-3 rounded-2xl bg-primary-light p-3 sm:p-4']) }}>
    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white text-primary shadow-sm">
        @icon('bell-alert', 'outline', 'size-5')
    </span>
    <p class="min-w-0 flex-1 text-sm leading-snug text-navy">{{ $message }}</p>
    <button type="button" :disabled="busy"
        x-on:click="busy = true; state = await window.immoNotifications.request(); busy = false"
        class="press shrink-0 rounded-xl bg-primary px-3.5 py-2 text-sm font-bold text-white hover:bg-primary-hover disabled:opacity-60">
        Activer
    </button>
</div>
