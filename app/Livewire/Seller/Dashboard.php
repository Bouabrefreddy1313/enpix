<?php

namespace App\Livewire\Seller;

use App\Enums\ConversationType;
use App\Enums\PropertyStatus;
use App\Models\PageVisit;
use App\Models\Property;
use App\Models\PropertyStatusLog;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * /vendeur — tableau de bord : KPI, alertes, vues par annonce (30 jours), dernières décisions.
 * Le vendeur voit les vues et le NOMBRE de personnes intéressées, jamais les conversations des clients.
 */
#[Layout('layouts::seller')]
#[Title('Tableau de bord')]
class Dashboard extends Component
{
    /** @return array<string, int> nombre d'annonces par statut */
    #[Computed]
    public function counts(): array
    {
        return Property::query()->ownedBy(auth()->user())
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    #[Computed]
    public function pendingChanges(): int
    {
        return Property::query()->ownedBy(auth()->user())->whereNotNull('pending_changes')->count();
    }

    /** Vues des 30 derniers jours, par annonce (les 8 plus vues). */
    #[Computed]
    public function views(): Collection
    {
        $ids = Property::query()->ownedBy(auth()->user())->pluck('id');

        if ($ids->isEmpty()) {
            return collect();
        }

        $views = PageVisit::query()
            ->whereIn('property_id', $ids)
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('property_id, count(*) as total')
            ->groupBy('property_id')
            ->orderByDesc('total')
            ->limit(8)
            ->pluck('total', 'property_id');

        $titles = Property::query()->whereIn('id', $views->keys())->get(['id', 'title', 'reference', 'slug'])->keyBy('id');

        return $views->map(fn ($total, $id) => [
            'property' => $titles->get($id),
            'total' => (int) $total,
        ])->filter(fn ($row) => $row['property'])->values();
    }

    #[Computed]
    public function totalViews(): int
    {
        $ids = Property::query()->ownedBy(auth()->user())->pluck('id');

        return $ids->isEmpty() ? 0 : PageVisit::query()->whereIn('property_id', $ids)->where('created_at', '>=', now()->subDays(30))->count();
    }

    /** Personnes intéressées : nombre de conversations clients sur ses biens (sans accès à leur contenu). */
    #[Computed]
    public function interested(): int
    {
        return \App\Models\Conversation::query()
            ->where('type', ConversationType::ClientAdmin)
            ->whereIn('property_id', Property::query()->ownedBy(auth()->user())->select('id'))
            ->count();
    }

    #[Computed]
    public function latestDecisions(): Collection
    {
        return PropertyStatusLog::query()
            ->whereIn('property_id', Property::query()->ownedBy(auth()->user())->select('id'))
            ->whereIn('to_status', [PropertyStatus::Publie->value, PropertyStatus::Refuse->value, PropertyStatus::ACorriger->value])
            ->where('user_id', '!=', auth()->id())
            ->with('property:id,title,reference,slug')
            ->latest('created_at')->latest('id')
            ->take(5)
            ->get();
    }

    public function render()
    {
        return view('livewire.seller.dashboard', [
            'profile' => auth()->user()->sellerProfile,
        ]);
    }
}
