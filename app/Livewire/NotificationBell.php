<?php

namespace App\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Cloche de notifications du header (admin, vendeur, client).
 * Le compteur est rafraîchi par wire:poll.visible.30s (compatible hébergement mutualisé, sans WebSocket) ;
 * la liste n'est chargée qu'à l'ouverture du menu.
 */
class NotificationBell extends Component
{
    public bool $open = false;

    #[Computed]
    public function unread(): int
    {
        return auth()->user()->unreadNotifications()->count();
    }

    #[Computed]
    public function items(): Collection
    {
        return auth()->user()->notifications()->latest()->take(12)->get();
    }

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    public function markAllAsRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
        unset($this->unread, $this->items);
    }

    /** Appelé par wire:poll : ne re-rend rien si le menu est fermé et le compteur inchangé. */
    public function refresh(): void
    {
        unset($this->unread, $this->items);
    }

    public function render()
    {
        return view('livewire.notification-bell');
    }
}
