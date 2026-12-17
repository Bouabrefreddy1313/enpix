{{-- Badge de statut cliquable : changement rapide du statut --}}
@if ($inTrash)
    <x-badge variant="neutral">Supprimée</x-badge>
@else
    <x-dropdown align="left" width="w-48">
        <x-slot:trigger>
            <button type="button" class="press inline-flex items-center gap-0.5 rounded-full" aria-label="Changer le statut de {{ $property->reference }}">
                <x-badge :variant="$property->status->badge()" dot>
                    {{ $property->status->label() }}
                    @icon('chevron-down', 'micro', '-mr-1 size-3.5 opacity-60')
                </x-badge>
            </button>
        </x-slot:trigger>

        <p class="px-3 pt-1.5 pb-1 text-[11px] font-semibold tracking-wide text-slate-400 uppercase">Changer le statut</p>
        @foreach (\App\Enums\PropertyStatus::cases() as $case)
            <x-dropdown-item
                :active="$property->status === $case"
                wire:click="changeStatus({{ $property->id }}, '{{ $case->value }}')">
                {{ $case->label() }}
            </x-dropdown-item>
        @endforeach
    </x-dropdown>
@endif
