{{--
    Bottom-sheet sur mobile, fenêtre centrée sur desktop.

    <x-modal name="confirm-delete" title="Supprimer l'annonce ?"> ... <x-slot:footer>...</x-slot:footer></x-modal>

    Ouvrir  : x-on:click="$dispatch('open-modal', 'confirm-delete')"   ou  $this->dispatch('open-modal', name: 'confirm-delete')
    Fermer  : x-on:click="$dispatch('close-modal', 'confirm-delete')"  ou  $this->dispatch('close-modal', name: 'confirm-delete')
    Livewire: <x-modal name="x" wire:model="showModal"> (synchronisé avec la propriété)
--}}
@props([
    'name',
    'title' => null,
    'show' => false,
    'maxWidth' => 'md',
    'closeable' => true,
])

@php
    $maxWidths = [
        'sm' => 'sm:max-w-sm',
        'md' => 'sm:max-w-md',
        'lg' => 'sm:max-w-lg',
        'xl' => 'sm:max-w-xl',
        '2xl' => 'sm:max-w-2xl',
    ];

    $model = $attributes->wire('model')->value();
@endphp

<div
    x-data="{
        show: @if ($model) $wire.entangle(@js($model)) @else @js((bool) $show) @endif,
        name: @js($name),
        matches(detail) {
            return (typeof detail === 'string' ? detail : detail?.name) === this.name;
        },
        close() { @if ($closeable) this.show = false @endif },
    }"
    x-on:open-modal.window="matches($event.detail) && (show = true)"
    x-on:close-modal.window="matches($event.detail) && (show = false)"
    x-on:keydown.escape.window="show && close()"
    x-show="show"
    x-cloak
    class="fixed inset-0 z-[70] flex items-end justify-center sm:items-center sm:p-6"
    role="dialog"
    aria-modal="true"
    @if ($title) aria-labelledby="modal-{{ $name }}-title" @endif
    {{ $attributes->whereDoesntStartWith('wire:model') }}
>
    {{-- Fond --}}
    <div
        x-show="show"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        x-on:click="close()"
        class="absolute inset-0 bg-navy/40 backdrop-blur-sm"
        aria-hidden="true"
    ></div>

    {{-- Panneau --}}
    <div
        x-show="show"
        x-trap.inert.noscroll="show"
        x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="translate-y-full opacity-0 sm:translate-y-4 sm:scale-95"
        x-transition:enter-end="translate-y-0 opacity-100 sm:scale-100"
        x-transition:leave="transition ease-in duration-200"
        x-transition:leave-start="translate-y-0 opacity-100 sm:scale-100"
        x-transition:leave-end="translate-y-full opacity-0 sm:translate-y-4 sm:scale-95"
        class="relative flex max-h-[90dvh] w-full flex-col overflow-hidden rounded-t-3xl bg-white shadow-lg sm:rounded-2xl {{ $maxWidths[$maxWidth] ?? $maxWidths['md'] }}"
    >
        {{-- Poignée (mobile) --}}
        <div class="flex justify-center pt-3 sm:hidden" aria-hidden="true">
            <span class="h-1.5 w-10 rounded-full bg-slate-200"></span>
        </div>

        @if ($title || $closeable)
            <div class="flex items-start justify-between gap-4 px-5 pt-3 sm:px-6 sm:pt-6">
                @if ($title)
                    <h2 id="modal-{{ $name }}-title" class="text-lg font-bold text-navy">{{ $title }}</h2>
                @else
                    <span></span>
                @endif

                @if ($closeable)
                    <button type="button" x-on:click="close()"
                        class="press -mr-2 -mt-1 flex size-10 items-center justify-center rounded-full text-muted hover:bg-slate-100 hover:text-navy"
                        aria-label="Fermer">
                        @icon('x-mark', 'outline', 'size-5')
                    </button>
                @endif
            </div>
        @endif

        <div class="overflow-y-auto overscroll-contain px-5 py-4 sm:px-6">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="safe-bottom border-t border-line bg-slate-50/60 px-5 py-4 sm:px-6">
                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    {{ $footer }}
                </div>
            </div>
        @else
            <div class="safe-bottom"></div>
        @endisset
    </div>
</div>
