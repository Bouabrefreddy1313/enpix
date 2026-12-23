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
    /**
     * Validation des annonces des vendeurs : en attente, temps moyen de validation (période), nouveaux vendeurs.
     *
     * @return array{pending: int, avg_hours: ?float, new_sellers: int}
     */
    #[Computed]
    public function moderation(): array
    {
        $stats = $this->stats;

        // Délai entre la soumission (passage en attente) et la décision suivante de l'admin
        $decisions = \App\Models\PropertyStatusLog::query()
            ->whereIn('to_status', ['publie', 'refuse', 'a_corriger'])
            ->where('from_status', 'en_attente')
            ->whereBetween('created_at', [$stats->from, $stats->to])
            ->with('property:id,submitted_at')
            ->get(['id', 'property_id', 'created_at']);

        $hours = $decisions
            ->filter(fn ($log) => $log->property?->submitted_at && $log->property->submitted_at->lte($log->created_at))
            ->map(fn ($log) => $log->property->submitted_at->diffInMinutes($log->created_at) / 60);

        return [
            'pending' => \App\Models\Property::query()->awaitingModeration()->count(),
            'avg_hours' => $hours->isNotEmpty() ? round($hours->avg(), 1) : null,
            'new_sellers' => \App\Models\User::role(\App\Models\User::ROLE_SELLER)->whereBetween('created_at', [$stats->from, $stats->to])->count(),
        ];
    }

    /**
     * Offre EnPix : annonces avec avantages, demandes de visite (période), économies annoncées et réalisées.
     *
     * @return array{listings: int, visits: int, announced: int, realized: int}
     */
    #[Computed]
    public function offers(): array
    {
        $stats = $this->stats;
        $offer = fn ($q) => $q->where(fn ($q) => $q->where('offre_frais_reduits', true)->orWhere('offre_visite_reduite', true));

        return [
            'listings' => \App\Models\Property::query()->published()->where($offer)->count(),
            'visits' => \App\Models\Conversation::query()
                ->whereBetween('visit_requested_at', [$stats->from, $stats->to])
                ->whereHas('property', $offer)->count(),
            // Économie annoncée : chaque locataire intéressé (discussion ouverte) par un logement EnPix à frais réduits
            'announced' => (int) \App\Models\Conversation::query()
                ->join('properties', 'properties.id', '=', 'conversations.property_id')
                ->where('properties.offre_frais_reduits', true)
                ->sum('properties.offre_economie'),
            // Économie réalisée : logements EnPix loués (montant figé à la location)
            'realized' => \App\Support\HomeCache::totalSavings(),
        ];
    }

    /** Codes de connexion envoyés (suivi des coûts SMS / WhatsApp). */
    #[Computed]
    public function otp(): array
    {
        return \App\Services\Otp\OtpService::stats();
    }

    public function chartKey(): string
    {
        return $this->stats->from->timestamp.'-'.$this->stats->to->timestamp;
    }

    public function render()
    {
        return view('livewire.admin.dashboard');
    }
}
