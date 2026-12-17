{{--
    Menu déroulant positionné en "fixed" : il n'est jamais coupé par un conteneur overflow (tableaux…).

    <x-dropdown>
        <x-slot:trigger><button type="button">…</button></x-slot:trigger>
        <x-dropdown-item icon="pencil" href="...">Modifier</x-dropdown-item>
        <x-dropdown-item icon="trash" danger wire:click="...">Supprimer</x-dropdown-item>
    </x-dropdown>
--}}
@props([
    'align' => 'right',
    'width' => 'w-56',
])

<div
    x-data="{
        open: false,
        ready: false,
        top: 0,
        left: 0,
        toggle() { this.open ? this.close() : this.show() },
        show() {
            this.ready = false;
            this.open = true;
            this.$nextTick(() => {
                const r = this.$refs.trigger.getBoundingClientRect();
                const m = this.$refs.menu;
                const w = m.offsetWidth, h = m.offsetHeight;
                let left = @js($align === 'right') ? r.right - w : r.left;
                left = Math.max(8, Math.min(left, window.innerWidth - w - 8));
                let top = r.bottom + 6;
                if (top + h > window.innerHeight - 8) top = Math.max(8, r.top - h - 6);
                this.top = top;
                this.left = left;
                this.ready = true;
            });
        },
        close() { this.open = false },
    }"
    x-on:click.outside="close()"
    x-on:keydown.escape.window="close()"
    x-on:scroll.window="close()"
    x-on:resize.window="close()"
    class="relative inline-flex"
>
    <div x-ref="trigger" x-on:click="toggle()" class="inline-flex">
        {{ $trigger }}
    </div>

    <div
        x-ref="menu"
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-100"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        x-on:click="close()"
        :style="`top:${top}px;left:${left}px;visibility:${ready ? 'visible' : 'hidden'}`"
        class="fixed z-[60] {{ $width }} origin-top overflow-hidden rounded-2xl bg-white p-1.5 text-left shadow-lg ring-1 ring-line"
        role="menu"
    >
        {{ $slot }}
    </div>
</div>
