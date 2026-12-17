<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\HandlesFavorites;
use Illuminate\Support\Collection;
use App\Support\HomeCache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app-mobile')]
#[Title('Annonces immobilières à Abidjan')]
class Home extends Component
{
    use HandlesFavorites;

    /** Catégories affichées en puces (type => [libellé pluriel, icône]). */
    public const CATEGORIES = [
        'appartement' => ['Appartements', 'building-office'],
        'maison' => ['Maisons', 'home'],
        'villa' => ['Villas', 'home-modern'],
        'studio' => ['Studios', 'key'],
        'terrain' => ['Terrains', 'map'],
        'bureau' => ['Bureaux', 'briefcase'],
        'magasin' => ['Magasins', 'building-storefront'],
    ];

    /** Annonces récentes (en cache 10 min). "À la une" et "Par commune" sont des composants différés. */
    #[Computed]
    public function recent(): Collection
    {
        return HomeCache::recent();
    }

    /** @return array<string, int> type => nombre d'annonces publiées (en cache 10 min) */
    #[Computed]
    public function categoryCounts(): array
    {
        return HomeCache::categoryCounts();
    }

    #[Computed]
    public function totalPublished(): int
    {
        return array_sum($this->categoryCounts);
    }

    public function render()
    {
        return view('livewire.pages.home');
    }
}
