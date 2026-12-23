<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\HandlesFavorites;
use Illuminate\Support\Collection;
use App\Support\HomeCache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts::app-mobile')]
class Home extends Component
{
    use HandlesFavorites;

    /** Catégories affichées en puces (type => icône) : liens vers /location/{type}. */
    public const CATEGORIES = [
        'studio' => 'key',
        'chambre_salon' => 'home',
        'appartement' => 'building-office',
        'maison_basse' => 'home-modern',
        'villa' => 'sparkles',
        'duplex' => 'building-office-2',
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

    /** Communes avec leur nombre d'annonces (rendu serveur : liens SEO vers /location/{commune}). */
    #[Computed]
    public function communes(): Collection
    {
        return HomeCache::communes();
    }

    public function render(\App\Services\Seo\SeoService $seo)
    {
        return view('livewire.pages.home')->layoutData(['seoData' => $seo->home()]);
    }
}
