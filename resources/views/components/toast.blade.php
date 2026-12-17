{{--
    Conteneur des toasts : déjà inclus dans les layouts app-mobile et admin.

    Déclencher :
      - Livewire  : $this->dispatch('toast', message: 'Annonce enregistrée', type: 'success');
      - Contrôleur: return redirect()->route('...')->with('toast', ['message' => '...', 'type' => 'success']);
                    (ou ->with('toast', 'Message simple'))
      - JS        : window.toast('Message', 'error')
    Types : success | error | warning | info
--}}
@php
    $flash = session('toast');
    $flash = is_string($flash) ? ['message' => $flash] : $flash;
@endphp

<div
    x-data
    @if ($flash) x-init="$nextTick(() => $store.toasts.push(@js($flash)))" @endif
    class="pointer-events-none fixed inset-x-0 bottom-toast z-[80] flex flex-col items-center gap-2 px-4 lg:bottom-6 lg:items-end lg:px-6"
    aria-live="polite"
    aria-atomic="false"
>
    <template x-for="toast in $store.toasts.items" :key="toast.id">
        <div
            x-show="toast.visible"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 translate-y-2"
            class="pointer-events-auto flex w-full max-w-sm animate-toast-in items-start gap-3 rounded-2xl bg-navy px-4 py-3 text-white shadow-lg"
            role="status"
        >
            <span
                class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full"
                :class="{
                    'bg-success': toast.type === 'success',
                    'bg-danger': toast.type === 'error',
                    'bg-warning': toast.type === 'warning',
                    'bg-primary': toast.type === 'info',
                }"
            >
                <svg x-show="toast.type === 'success'" class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                <svg x-show="toast.type === 'error'" class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.3 5.3a1 1 0 0 1 1.4 0L10 7.6l2.3-2.3a1 1 0 1 1 1.4 1.4L11.4 9l2.3 2.3a1 1 0 0 1-1.4 1.4L10 10.4l-2.3 2.3a1 1 0 0 1-1.4-1.4L8.6 9 6.3 6.7a1 1 0 0 1 0-1.4Z"/></svg>
                <svg x-show="toast.type === 'warning' || toast.type === 'info'" class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 4a1.25 1.25 0 1 1 0 2.5A1.25 1.25 0 0 1 10 4Zm-1 4.5h2V16H9V8.5Z"/></svg>
            </span>

            <div class="min-w-0 flex-1" :class="toast.url && 'cursor-pointer'"
                x-on:click="if (toast.url) { $store.toasts.dismiss(toast.id); Livewire.navigate(toast.url) }"
                :role="toast.url ? 'link' : null">
                <p x-show="toast.title" x-text="toast.title" class="truncate text-sm font-semibold"></p>
                <p x-text="toast.message" class="line-clamp-2 text-sm leading-snug text-white/90"></p>
                <p x-show="toast.url" class="mt-0.5 text-xs font-semibold text-sky-300">Ouvrir la discussion →</p>
            </div>

            <button type="button" x-on:click="$store.toasts.dismiss(toast.id)"
                class="-mr-1 flex size-7 shrink-0 items-center justify-center rounded-full text-white/60 hover:bg-white/10 hover:text-white"
                aria-label="Fermer la notification">
                <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.3 5.3a1 1 0 0 1 1.4 0L10 7.6l2.3-2.3a1 1 0 1 1 1.4 1.4L11.4 9l2.3 2.3a1 1 0 0 1-1.4 1.4L10 10.4l-2.3 2.3a1 1 0 0 1-1.4-1.4L8.6 9 6.3 6.7a1 1 0 0 1 0-1.4Z"/></svg>
            </button>
        </div>
    </template>
</div>
