<?php

namespace App\Livewire\Property;

use App\Livewire\Concerns\HandlesFavorites;
use App\Models\Property;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Logements similaires" (même commune ou même type) en bas de la fiche — chargé à l'approche (chargement différé : lazy à l'inclusion).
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

    #[Locked]
    public int $rooms = 0;

    #[Locked]
    public int $price = 0;

    public function mount(Property $property): void
    {
        $this->propertyId = $property->id;
        $this->commune = $property->commune;
        $this->type = $property->type->value;
        $this->rooms = (int) $property->rooms;
        $this->price = (int) $property->price;
    }

    #[Computed]
    public function properties(): Collection
    {
        return Property::query()
            ->published()
            ->forCards()
            ->whereKeyNot($this->propertyId)
            ->where(fn ($q) => $q->where('commune', $this->commune)->orWhere('type', $this->type))
            // Même commune ET même type (même nombre de pièces d'abord), puis même commune, puis même type ;
            // à égalité, le loyer le plus proche
            ->orderByRaw('case when commune = ? and type = ? and rooms = ? then 0 when commune = ? and type = ? then 1 when commune = ? then 2 else 3 end',
                [$this->commune, $this->type, $this->rooms, $this->commune, $this->type, $this->commune])
            ->orderByRaw('abs(coalesce(price, 0) - ?)', [$this->price])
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
