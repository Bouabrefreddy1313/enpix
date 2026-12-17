<?php

namespace App\Livewire\Admin\Dashboard;

use App\Services\DashboardStats;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Graphiques Chart.js + classements du tableau de bord — composant différé (chargement différé : lazy à l'inclusion).
 * Recréé (clé différente) à chaque changement de période.
 */
class Insights extends Component
{
    #[Locked]
    public string $period = '30j';

    #[Locked]
    public string $start = '';

    #[Locked]
    public string $end = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    public function placeholder()
    {
        return view('livewire.placeholders.block', ['class' => 'grid gap-4 xl:grid-cols-3 xl:gap-6', 'height' => 'h-80']);
    }

    public function render()
    {
        return view('livewire.admin.dashboard.insights', [
            'stats' => DashboardStats::for($this->period, $this->start, $this->end),
        ]);
    }
}
