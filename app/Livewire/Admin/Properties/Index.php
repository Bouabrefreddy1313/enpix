<?php

namespace App\Livewire\Admin\Properties;

use App\Enums\PropertyStatus;
use App\Models\Property;
use App\Services\PropertyService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::admin')]
#[Title('Annonces')]
class Index extends Component
{
    use WithPagination;

    /** Colonnes triables : clé d'URL => colonne SQL */
    private const SORTABLE = [
        'reference' => 'id',
        'title' => 'title',
        'price' => 'price',
        'commune' => 'commune',
        'status' => 'status',
        'views' => 'views_count',
        'messages' => 'messages_count',
        'date' => 'created_at',
    ];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** Statut, ou "corbeille" pour les annonces supprimées. */
    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $transaction = '';

    #[Url(except: '')]
    public string $commune = '';

    #[Url(except: 'date')]
    public string $sort = 'date';

    #[Url(except: 'desc')]
    public string $direction = 'desc';

    public ?int $deletingId = null;

    public function updating(string $name): void
    {
        if (in_array($name, ['search', 'status', 'type', 'transaction', 'commune'], true)) {
            $this->resetPage();
        }
    }

    public function sortBy(string $column): void
    {
        if (! array_key_exists($column, self::SORTABLE)) {
            return;
        }

        $this->direction = $this->sort === $column && $this->direction === 'asc' ? 'desc' : 'asc';
        $this->sort = $column;
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'status', 'type', 'transaction', 'commune');
        $this->resetPage();
    }

    #[Computed]
    public function hasFilters(): bool
    {
        return $this->search !== '' || $this->status !== '' || $this->type !== '' || $this->transaction !== '' || $this->commune !== '';
    }

    #[Computed]
    public function properties(): LengthAwarePaginator
    {
        $column = self::SORTABLE[$this->sort] ?? 'created_at';
        $direction = $this->direction === 'asc' ? 'asc' : 'desc';

        return Property::query()
            // Seule la couverture est chargée (pas les 30 photos de chaque annonce)
            ->with(['media' => fn ($q) => $q->where('collection_name', 'cover')])
            // Messages reçus = messages envoyés par les clients
            ->withCount(['messages as messages_count' => fn (Builder $q) => $q->whereColumn('messages.sender_id', 'conversations.user_id')])
            ->when($this->status === 'corbeille', fn (Builder $q) => $q->onlyTrashed())
            ->when($this->status !== '' && $this->status !== 'corbeille', fn (Builder $q) => $q->where('status', $this->status))
            ->filter([
                'q' => $this->search,
                'type' => $this->type,
                'transaction' => $this->transaction,
                'commune' => $this->commune,
            ])
            ->orderBy($column, $direction)
            ->orderBy('id', $direction)
            ->paginate(12);
    }

    /* ======================== Actions ======================== */

    public function changeStatus(int $id, string $status, PropertyService $service): void
    {
        $property = $this->find($id);
        $this->authorize('update', $property);

        $new = PropertyStatus::tryFrom($status);
        if (! $new) {
            $this->toast('Statut invalide.', 'error');

            return;
        }

        $service->changeStatus($property, $new);
        $this->toast("{$property->reference} : statut « {$new->label()} ».");
    }

    public function toggleFeatured(int $id, PropertyService $service): void
    {
        $property = $this->find($id);
        $this->authorize('update', $property);

        $service->toggleFeatured($property);
        $this->toast($property->is_featured ? "{$property->reference} mise en avant." : "{$property->reference} n'est plus mise en avant.");
    }

    public function duplicate(int $id, PropertyService $service): void
    {
        $property = $this->find($id);
        $this->authorize('duplicate', $property);

        $copy = $service->duplicate($property);

        session()->flash('toast', ['message' => "Annonce dupliquée : {$copy->reference} (brouillon).", 'type' => 'success']);
        $this->redirectRoute('admin.properties.edit', $copy, navigate: true);
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = $this->find($id)->id;
        $this->dispatch('open-modal', name: 'confirm-property-delete');
    }

    public function delete(): void
    {
        if (! $this->deletingId) {
            return;
        }

        $property = $this->find($this->deletingId);
        $this->authorize('delete', $property);

        $property->delete(); // soft delete
        $this->deletingId = null;

        $this->dispatch('close-modal', name: 'confirm-property-delete');
        $this->toast("{$property->reference} déplacée dans la corbeille.");
    }

    public function restore(int $id): void
    {
        $property = Property::onlyTrashed()->findOrFail($id);
        $this->authorize('restore', $property);

        $property->restore();
        $this->toast("{$property->reference} restaurée.");
    }

    #[Computed]
    public function deletingProperty(): ?Property
    {
        return $this->deletingId ? Property::find($this->deletingId) : null;
    }

    private function find(int $id): Property
    {
        return Property::query()->findOrFail($id);
    }

    private function toast(string $message, string $type = 'success'): void
    {
        $this->dispatch('toast', message: $message, type: $type);
    }

    public function render()
    {
        return view('livewire.admin.properties.index', [
            'statuses' => PropertyStatus::cases(),
        ]);
    }
}
