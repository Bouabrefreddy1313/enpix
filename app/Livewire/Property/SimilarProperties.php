<?php

namespace App\Livewire\Property;

use App\Livewire\Concerns\HandlesFavorites;
use App\Models\Property;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Biens similaires" (même commune ou même type) en bas de la fiche — chargé à l'approche (chargement différé : lazy à l'inclusion).
 */
class SimilarProperties extends Component
{
    use HandlesFavorites;

    #[Locked]
    public int $propertyId;

    #[Locked]
    public string $commune;

    #[Locked]
    public string $type;

    public function mount(Property $property): void
    {
        $this->propertyId = $property->id;
        $this->commune = $property->commune;
        $this->type = $property->type->value;
    }

    #[Computed]
    public function properties(): Collection
    {
        return Property::query()
            ->published()
            ->forCards()
            ->whereKeyNot($this->propertyId)
            ->where(fn ($q) => $q->where('commune', $this->commune)->orWhere('type', $this->type))
            // Même commune ET même type d'abord, puis même commune, puis même type
            ->orderByRaw('case when commune = ? and type = ? then 0 when commune = ? then 1 else 2 end', [$this->commune, $this->type, $this->commune])
            ->latest('published_at')
            ->take(8)
            ->get();
    }

    public function placeholder()
    {
        return view('livewire.placeholders.cards', ['title' => true, 'count' => 3]);
    }

    public function render()
    {
        return view('livewire.property.similar-properties');
    }
}
