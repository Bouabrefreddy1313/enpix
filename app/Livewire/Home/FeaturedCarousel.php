<?php

namespace App\Livewire\Home;

use App\Livewire\Concerns\HandlesFavorites;
use App\Support\HomeCache;
use Livewire\Component;

/**
 * Carrousel "À la une" de l'accueil — chargé APRÈS l'affichage de la page (chargement différé : lazy à l'inclusion).
 * Swiper n'est téléchargé que lorsque ce bloc apparaît (import dynamique dans carousel.js).
 */
class FeaturedCarousel extends Component
{
    use HandlesFavorites;

    public function placeholder()
    {
        return view('livewire.placeholders.cards', ['title' => true, 'count' => 3]);
    }

    public function render()
    {
        return view('livewire.home.featured-carousel', ['properties' => HomeCache::featured()]);
    }
}
