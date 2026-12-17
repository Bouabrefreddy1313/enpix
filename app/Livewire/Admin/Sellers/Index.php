<?php

namespace App\Livewire\Admin\Sellers;

use App\Models\SellerProfile;
use App\Models\User;
use App\Services\ConversationService;
use App\Support\HomeCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * /admin/vendeurs — vendeurs : annonces par statut, vérification, notes privées, suspension.
 * Suspendre un vendeur masque toutes ses annonces (scope published()) et bloque la publication.
 */
#[Layout('layouts::admin')]
#[Title('Vendeurs')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'filtre', except: 'tous')]
    public string $filter = 'tous';

    /** Notes privées en cours d'édition. */
    public ?int $editingNotes = null;

    public string $notes = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'filter'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function sellers(): LengthAwarePaginator
    {
        $term = trim($this->search);
        $count = fn (string $status) => fn (Builder $q) => $q->where('status', $status);

        return User::role(User::ROLE_SELLER)
            ->with('sellerProfile.user:id,name')
            ->withCount([
                'properties as published_count' => $count('publie'),
                'properties as pending_count' => $count('en_attente'),
                'properties as to_fix_count' => $count('a_corriger'),
                'properties as refused_count' => $count('refuse'),
                'properties as total_count',
            ])
            ->when($term !== '', function (Builder $q) use ($term) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';
                $digits = preg_replace('/\D/', '', $term);

                $q->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)
                    ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('phone', 'like', '%'.$digits.'%'))
                    ->orWhereHas('sellerProfile', fn ($p) => $p->where('agency_name', 'like', $like)));
            })
            ->when($this->filter === 'a-verifier', fn ($q) => $q->whereHas('sellerProfile', fn ($p) => $p->where('is_verified', false)))
            ->when($this->filter === 'verifies', fn ($q) => $q->whereHas('sellerProfile', fn ($p) => $p->where('is_verified', true)))
            ->when($this->filter === 'suspendus', fn ($q) => $q->whereHas('sellerProfile', fn ($p) => $p->whereNotNull('suspended_at')))
            ->latest()
            ->paginate(20);
    }

    public function toggleVerified(int $userId): void
    {
        $profile = $this->profile($userId);
        $profile->forceFill(['is_verified' => ! $profile->is_verified])->save();

        unset($this->sellers);
        $this->dispatch('toast', message: $profile->is_verified ? 'Vendeur vérifié.' : 'Vérification retirée.', type: 'success');
    }

    public function toggleSuspended(int $userId): void
    {
        $profile = $this->profile($userId);
        $profile->forceFill(['suspended_at' => $profile->suspended_at ? null : now()])->save();
        HomeCache::flush();

        unset($this->sellers);
        $this->dispatch('toast',
            message: $profile->suspended_at ? 'Vendeur suspendu : ses annonces sont masquées.' : 'Suspension levée : ses annonces publiées sont de nouveau visibles.',
            type: $profile->suspended_at ? 'warning' : 'success');
    }

    public function editNotes(int $userId): void
    {
        $this->editingNotes = $userId;
        $this->notes = (string) $this->profile($userId)->notes_admin;
    }

    public function saveNotes(): void
    {
        $this->validate(['notes' => ['nullable', 'string', 'max:5000']]);

        $this->profile((int) $this->editingNotes)->forceFill(['notes_admin' => trim($this->notes) ?: null])->save();

        $this->reset('editingNotes', 'notes');
        unset($this->sellers);
        $this->dispatch('toast', message: 'Notes enregistrées.', type: 'success');
    }

    /** Écrire au vendeur (conversation vendeur ↔ admin « support »). */
    public function message(int $userId, ConversationService $conversations): void
    {
        $seller = User::role(User::ROLE_SELLER)->findOrFail($userId);
        $conversation = $conversations->openWithSeller($seller);

        $this->redirectRoute('admin.conversations.index', ['c' => $conversation->id, 'type' => 'vendeur_admin'], navigate: true);
    }

    private function profile(int $userId): SellerProfile
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $user = User::role(User::ROLE_SELLER)->findOrFail($userId);

        return $user->sellerProfile ?? $user->sellerProfile()->create([]);
    }

    public function render()
    {
        return view('livewire.admin.sellers.index');
    }
}
