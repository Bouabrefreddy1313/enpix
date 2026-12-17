<?php

namespace App\Livewire\Admin\Moderation;

use App\Enums\PropertyStatus;
use App\Models\Property;
use App\Services\PropertyModerationService;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * /admin/validation — file d'attente des annonces des vendeurs (les plus anciennes d'abord),
 * avec validation en lot.
 */
#[Layout('layouts::admin')]
#[Title('Validation des annonces')]
class Index extends Component
{
    use WithPagination;

    public const TABS = [
        'a-valider' => 'À valider',
        'a-corriger' => 'Chez le vendeur (à corriger)',
        'refusees' => 'Refusées',
    ];

    #[Url(as: 'onglet', except: 'a-valider')]
    public string $tab = 'a-valider';

    /** @var list<int> annonces cochées (validation en lot) */
    public array $selected = [];

    public bool $photosVerified = false;

    public function mount(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'a-valider';
        }
    }

    public function updatedTab(): void
    {
        $this->selected = [];
        $this->resetPage();
    }

    #[Computed]
    public function counts(): array
    {
        return [
            'a-valider' => Property::query()->awaitingModeration()->count(),
            'a-corriger' => Property::query()->where('status', PropertyStatus::ACorriger)->count(),
            'refusees' => Property::query()->where('status', PropertyStatus::Refuse)->count(),
        ];
    }

    #[Computed]
    public function properties(): LengthAwarePaginator
    {
        return Property::query()
            ->when($this->tab === 'a-valider', fn ($q) => $q->awaitingModeration())
            ->when($this->tab === 'a-corriger', fn ($q) => $q->where('status', PropertyStatus::ACorriger))
            ->when($this->tab === 'refusees', fn ($q) => $q->where('status', PropertyStatus::Refuse))
            ->with([
                'owner:id,name,email',
                'owner.sellerProfile',
                'media' => fn ($q) => $q->whereIn('collection_name', ['cover', 'images'])->orderBy('order_column'),
            ])
            ->withCount(['statusLogs as submissions_count' => fn ($q) => $q->where('to_status', PropertyStatus::EnAttente->value)])
            // Les plus anciennes en premier
            ->orderByRaw('coalesce(submitted_at, updated_at) asc')
            ->paginate(20);
    }

    /** Validation en lot : nouvelles annonces approuvées, modifications appliquées. */
    public function approveSelected(PropertyModerationService $moderation): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $this->resetErrorBag();

        if ($this->selected === []) {
            return;
        }

        if (! $this->photosVerified) {
            $this->addError('photosVerified', 'Confirmez avoir vérifié les photos (aucune coordonnée visible).');

            return;
        }

        $done = 0;

        foreach (Property::query()->awaitingModeration()->whereIn('id', $this->selected)->get() as $property) {
            $property->status === PropertyStatus::EnAttente
                ? $moderation->approve($property, auth()->user(), photosVerified: true)
                : $moderation->approveChanges($property, auth()->user(), photosVerified: true);
            $done++;
        }

        $this->reset('selected', 'photosVerified');
        unset($this->properties, $this->counts);

        $this->dispatch('toast', message: $done.' annonce'.($done > 1 ? 's' : '').' validée'.($done > 1 ? 's' : '').'.', type: 'success');
    }

    public function render()
    {
        return view('livewire.admin.moderation.index');
    }
}
