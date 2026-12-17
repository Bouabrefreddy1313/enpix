<?php

namespace App\Livewire\Admin;

use App\Services\DashboardStats;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * /admin — tableau de bord : KPI, graphiques, classements et activité récente.
 */
#[Layout('layouts::admin')]
#[Title('Tableau de bord')]
class Dashboard extends Component
{
    #[Url(as: 'periode', except: '30j')]
    public string $period = '30j';

    #[Url(as: 'du', except: '')]
    public string $start = '';

    #[Url(as: 'au', except: '')]
    public string $end = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        if (! array_key_exists($this->period, DashboardStats::PERIODS)) {
            $this->period = '30j';
        }

        if ($this->period === 'perso' && ($this->start === '' || $this->end === '')) {
            $this->start = now()->subDays(29)->toDateString();
            $this->end = now()->toDateString();
        }
    }

    public function setPeriod(string $period): void
    {
        if (array_key_exists($period, DashboardStats::PERIODS)) {
            $this->period = $period;
            $this->mount();
            unset($this->stats);
        }
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['start', 'end'], true)) {
            $this->period = 'perso';
            unset($this->stats);
        }
    }

    #[Computed]
    public function stats(): DashboardStats
    {
        return DashboardStats::for($this->period, $this->start, $this->end);
    }

    /** Clé qui change avec la période : force la recréation des graphiques Chart.js. */
    public function chartKey(): string
    {
        return $this->stats->from->timestamp.'-'.$this->stats->to->timestamp;
    }

    public function render()
    {
        return view('livewire.admin.dashboard');
    }
}
