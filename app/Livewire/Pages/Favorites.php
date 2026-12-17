<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\HandlesFavorites;
use App\Models\Property;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * /favoris — annonces enregistrées par le client (raccourci de l'application installée).
 */
#[Layout('layouts::app-mobile')]
#[Title('Mes favoris')]
class Favorites extends Component
{
    use HandlesFavorites;

    public const PAGE_SIZE = 12;

    public int $perPage = self::PAGE_SIZE;

    #[Computed]
    public function properties(): Collection
    {
        return Property::query()
            ->whereIn('id', $this->favoriteIds)
            ->published()
            ->forCards()
            ->latest('published_at')
            ->take($this->perPage)
            ->get();
    }

    #[Computed]
    public function hasMore(): bool
    {
        return count($this->favoriteIds) > $this->perPage;
    }

    public function loadMore(): void
    {
        $this->perPage += self::PAGE_SIZE;
        unset($this->properties, $this->hasMore);
    }

    /** Un cœur retiré depuis cette page fait disparaître la carte au prochain rendu. */
    #[On('favorite-toggled')]
    public function refresh(): void
    {
        unset($this->favoriteIds, $this->properties);
    }

    public function render()
    {
        return view('livewire.pages.favorites');
    }
}
