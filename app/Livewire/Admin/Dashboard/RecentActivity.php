<?php

namespace App\Livewire\Admin\Dashboard;

use App\Models\Message;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Activité récente du tableau de bord (messages, inscriptions, annonces) — composant différé.
 */
class RecentActivity extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    #[Computed]
    public function latestMessages(): Collection
    {
        return Message::query()
            ->select('messages.*')
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->whereColumn('messages.sender_id', 'conversations.user_id') // messages des clients
            ->with(['sender:id,name', 'conversation.property' => fn ($q) => $q->select('id', 'reference', 'title', 'deleted_at')])
            ->latest('messages.id')
            ->take(6)
            ->get();
    }

    #[Computed]
    public function latestClients(): Collection
    {
        return User::role(User::ROLE_CLIENT)->latest()->take(6)->get(['id', 'name', 'phone', 'created_at']);
    }

    #[Computed]
    public function latestProperties(): Collection
    {
        return Property::query()
            ->with(['media' => fn ($q) => $q->where('collection_name', 'cover')])
            ->latest()
            ->take(6)
            ->get();
    }

    public function placeholder()
    {
        return view('livewire.placeholders.block', ['height' => 'h-72']);
    }

    public function render()
    {
        return view('livewire.admin.dashboard.activity');
    }
}
