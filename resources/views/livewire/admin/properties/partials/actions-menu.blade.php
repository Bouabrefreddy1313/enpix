{{-- Menu "…" des actions d'une annonce --}}
<x-dropdown width="w-56">
    <x-slot:trigger>
        <button type="button" class="press -m-1.5 flex size-9 items-center justify-center rounded-full text-muted hover:bg-slate-100 hover:text-navy"
            aria-label="Actions pour {{ $property->reference }}">
            @icon('ellipsis-vertical', 'outline', 'size-5')
        </button>
    </x-slot:trigger>

    @if ($inTrash)
        <x-dropdown-item icon="arrow-uturn-left" wire:click="restore({{ $property->id }})">Restaurer</x-dropdown-item>
    @else
        @if ($publicUrl)
            <x-dropdown-item icon="eye" :href="$publicUrl" :navigate="false" target="_blank" rel="noopener">Voir sur le site</x-dropdown-item>
        @endif
        <x-dropdown-item icon="pencil-square" :href="route('admin.properties.edit', $property)">Modifier</x-dropdown-item>
        <x-dropdown-item icon="document-duplicate" wire:click="duplicate({{ $property->id }})">Dupliquer</x-dropdown-item>
        <x-dropdown-item icon="star" wire:click="toggleFeatured({{ $property->id }})">
            {{ $property->is_featured ? 'Retirer de la une' : 'Mettre en avant' }}
        </x-dropdown-item>
        <div class="my-1 border-t border-line"></div>
        <x-dropdown-item icon="trash" danger wire:click="confirmDelete({{ $property->id }})">Supprimer</x-dropdown-item>
    @endif
</x-dropdown>
