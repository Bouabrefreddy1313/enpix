<?php

namespace App\Livewire\Home;

use App\Support\HomeCache;
use Livewire\Component;

/**
 * Section "Par commune" de l'accueil — chargée quand elle approche de l'écran (chargement différé : lazy à l'inclusion).
 */
class CommuneGrid extends Component
{
    public function placeholder()
    {
        return view('livewire.placeholders.block', ['class' => 'mx-auto mt-12 max-w-7xl px-4 lg:mt-16 lg:px-8', 'height' => 'h-64']);
    }

    public function render()
    {
        return view('livewire.home.commune-grid', ['communes' => HomeCache::communes()]);
    }
}
