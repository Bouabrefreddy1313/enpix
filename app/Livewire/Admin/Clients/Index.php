<?php

namespace App\Livewire\Admin\Clients;

use App\Models\User;
use App\Queries\ClientDirectory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * /admin/clients — clients inscrits, conversations, dernière activité, export CSV.
 */
#[Layout('layouts::admin')]
#[Title('Clients')]
class Index extends Component
{
    use WithPagination;

    public const SORTS = [
        'recent' => 'Inscription récente',
        'activity' => 'Dernière activité',
        'conversations' => 'Nombre de conversations',
        'name' => 'Nom (A → Z)',
    ];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'tri', except: 'recent')]
    public string $sort = 'recent';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['search', 'sort'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function clients(): LengthAwarePaginator
    {
        return ClientDirectory::query($this->search, array_key_exists($this->sort, self::SORTS) ? $this->sort : 'recent')->paginate(20);
    }

    #[Computed]
    public function totalClients(): int
    {
        return User::role(User::ROLE_CLIENT)->count();
    }

    public function render()
    {
        return view('livewire.admin.clients.index');
    }
}
