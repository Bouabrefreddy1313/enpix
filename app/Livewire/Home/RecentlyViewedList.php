<?php

namespace App\Livewire\Home;

use App\Livewire\Concerns\HandlesFavorites;
use App\Services\RecentlyViewed;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Section « Vus récemment » de l'accueil : l'historique local (invité) est transmis par le navigateur
 * après l'affichage ; un compte connecté reçoit son historique en base (fusionné avec le local).
 */
class RecentlyViewedList extends Component
{
    use HandlesFavorites;

    /** @var list<int> */
    public array $ids = [];

    public bool $loaded = false;

    /** @param list<int> $ids historique localStorage */
    public function load(array $ids, RecentlyViewed $recent): void
    {
        $this->ids = array_slice(array_values(array_filter(array_map('intval', $ids))), 0, RecentlyViewed::LIMIT);

        if ($user = auth()->user()) {
            $recent->merge($user, $this->ids);
        }

        $this->loaded = true;
    }

    public function properties(): Collection
    {
        return $this->loaded ? app(RecentlyViewed::class)->properties(auth()->user(), $this->ids, 8) : collect();
    }

    public function render()
    {
        return view('livewire.home.recently-viewed-list', ['properties' => $this->properties()]);
    }
}
