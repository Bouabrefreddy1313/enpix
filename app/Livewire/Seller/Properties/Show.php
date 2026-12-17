<?php

namespace App\Livewire\Seller\Properties;

use App\Enums\ConversationType;
use App\Models\PageVisit;
use App\Models\Property;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * /vendeur/annonces/{slug} — statistiques et historique d'une annonce du vendeur.
 * Vues, personnes intéressées (nombre uniquement), journal simplifié (sans les commentaires internes de l'admin).
 */
#[Layout('layouts::seller')]
class Show extends Component
{
    public Property $property;

    public function mount(Property $property): void
    {
        $this->authorize('view', $property);
        $this->property = $property;
    }

    /** Vues par jour sur 30 jours. */
    #[Computed]
    public function daily(): Collection
    {
        $rows = PageVisit::query()
            ->where('property_id', $this->property->id)
            ->where('created_at', '>=', now()->subDays(29)->startOfDay())
            ->selectRaw('date(created_at) as day, count(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        return collect(range(29, 0))->map(function (int $daysAgo) use ($rows) {
            $day = now()->subDays($daysAgo)->toDateString();

            return ['day' => $day, 'total' => (int) ($rows[$day] ?? 0)];
        });
    }

    #[Computed]
    public function interested(): int
    {
        return $this->property->conversations()->where('type', ConversationType::ClientAdmin)->count();
    }

    #[Computed]
    public function timeline(): Collection
    {
        return $this->property->statusLogs()->take(20)->get();
    }

    public function render()
    {
        return view('livewire.seller.properties.show')->title($this->property->reference.' · Statistiques');
    }
}
