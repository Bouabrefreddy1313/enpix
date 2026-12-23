<?php

namespace App\Livewire\Conversations;

use App\Models\Conversation;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * /messages — conversations du client connecté (une par bien).
 */
#[Layout('layouts::app-mobile')]
#[Title('Messages')]
class Index extends Component
{
    #[Locked]
    public int $userId;

    public function mount(): void
    {
        $this->userId = auth()->id();
    }

    /** Rafraîchit la liste quand l'agence répond (temps réel). En mode polling : wire:poll dans la vue. */
    #[On('echo-private:user.{userId},.message.sent')]
    public function refreshList(): void
    {
        unset($this->conversations);
    }

    #[Computed]
    public function conversations(): Collection
    {
        return Conversation::query()
            ->forClient(auth()->user())
            ->with([
                'property' => fn ($q) => $q->select('id', 'title', 'slug', 'price', 'nightly_price', 'lease_duration', 'commune', 'quartier', 'reference', 'type', 'rooms', 'deleted_at'),
                'property.media' => fn ($q) => $q->whereIn('collection_name', ['cover']),
                'latestMessage.media',
            ])
            ->inboxOrder()
            ->get();
    }

    public function render()
    {
        return view('livewire.conversations.index');
    }
}
