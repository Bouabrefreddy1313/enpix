<?php

namespace App\Livewire\Seller\Properties;

use App\Enums\ConversationType;
use App\Enums\PropertyStatus;
use App\Models\Property;
use App\Services\PropertyModerationService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * /vendeur/annonces — « Mes annonces » par onglet, avec les actions permises selon le statut.
 */
#[Layout('layouts::seller')]
#[Title('Mes annonces')]
class Index extends Component
{
    use WithPagination;

    /** onglet => statuts */
    public const TABS = [
        'toutes' => ['label' => 'Toutes', 'statuses' => null],
        'en-ligne' => ['label' => 'En ligne', 'statuses' => ['publie', 'reserve']],
        'en-attente' => ['label' => 'En attente', 'statuses' => ['en_attente']],
        'a-corriger' => ['label' => 'À corriger', 'statuses' => ['a_corriger']],
        'refusees' => ['label' => 'Refusées', 'statuses' => ['refuse']],
        'brouillons' => ['label' => 'Brouillons', 'statuses' => ['brouillon']],
        'cloturees' => ['label' => 'Louées / vendues', 'statuses' => ['loue', 'vendu']],
    ];

    #[Url(as: 'onglet', except: 'toutes')]
    public string $tab = 'toutes';

    public function mount(): void
    {
        $this->authorize('viewAny', Property::class);

        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'toutes';
        }
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function counts(): array
    {
        $byStatus = Property::query()->ownedBy(auth()->user())
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(self::TABS)->map(fn ($tab) => $tab['statuses'] === null
            ? (int) $byStatus->sum()
            : (int) collect($tab['statuses'])->sum(fn ($s) => $byStatus[$s] ?? 0))->all();
    }

    #[Computed]
    public function properties(): LengthAwarePaginator
    {
        $statuses = self::TABS[$this->tab]['statuses'];

        return Property::query()
            ->ownedBy(auth()->user())
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->with(['media' => fn ($q) => $q->whereIn('collection_name', ['cover', 'images'])->orderBy('order_column')])
            ->withCount(['conversations as interested_count' => fn ($q) => $q->where('type', ConversationType::ClientAdmin)])
            ->latest('updated_at')
            ->paginate(12);
    }

    public function submit(int $id, PropertyModerationService $moderation): void
    {
        $property = $this->find($id);
        $this->authorize('submit', $property);

        try {
            $moderation->submit($property, auth()->user());
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: collect($e->errors())->flatten()->first(), type: 'error');

            return;
        }

        unset($this->properties, $this->counts);
        $this->dispatch('toast', message: 'Annonce envoyée pour validation. Nous vous prévenons dès qu\'elle est en ligne.', type: 'success');
    }

    public function close(int $id, string $status, PropertyModerationService $moderation): void
    {
        $property = $this->find($id);
        $this->authorize('close', $property);

        $target = PropertyStatus::tryFrom($status);
        abort_unless($target && in_array($target, PropertyStatus::sellerClosable(), true), 422);

        $moderation->close($property, auth()->user(), $target);

        unset($this->properties, $this->counts);
        $this->dispatch('toast', message: 'Logement marqué loué : il reste visible 60 jours avec la mention « loué », puis il est retiré.', type: 'success');
    }

    public function delete(int $id): void
    {
        $property = $this->find($id);
        $this->authorize('delete', $property);

        $property->delete();

        unset($this->properties, $this->counts);
        $this->dispatch('toast', message: 'Brouillon supprimé.', type: 'info');
    }

    private function find(int $id): Property
    {
        return Property::query()->ownedBy(auth()->user())->findOrFail($id);
    }

    public function render()
    {
        return view('livewire.seller.properties.index');
    }
}
