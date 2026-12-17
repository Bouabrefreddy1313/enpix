<?php

namespace App\Livewire;

use App\Support\Chat;
use App\Support\UnreadMessages;
use Livewire\Component;

/**
 * Compteur de messages non lus (invisible), placé une fois dans chaque layout.
 * Il diffuse l'événement navigateur "unread-count" que les badges (Alpine) écoutent.
 *
 *  - reverb  : se met à jour à la réception d'un message (user.{id} ou admin.inbox)
 *  - polling : mis à jour à chaque page (pas de polling global : seul le chat ouvert interroge le serveur)
 */
class UnreadCounter extends Component
{
    public int $count = 0;

    public function mount(): void
    {
        $this->count = $this->compute();

        // L'en-tête et la barre d'onglets sont conservés entre les pages (@persist) : on les synchronise
        $this->dispatch('unread-count', count: $this->count);
    }

    /**
     * Les écouteurs dépendent du rôle (un client ne peut pas écouter admin.inbox) :
     * ils sont donc déclarés dynamiquement plutôt qu'avec #[On].
     */
    public function getListeners(): array
    {
        $listeners = ['unread-changed' => 'refreshCount'];

        if (Chat::realtime() && auth()->check()) {
            if (auth()->user()->isAdmin()) {
                $listeners['echo-private:admin.inbox,.message.sent'] = 'refreshCount';
            } else {
                $listeners['echo-private:user.'.auth()->id().',.message.sent'] = 'refreshCount';
            }
        }

        return $listeners;
    }

    public function refreshCount(): void
    {
        $count = $this->compute();

        if ($count > $this->count && Chat::polling()) {
            $this->dispatch('unread-increased', count: $count);
        }

        if ($count !== $this->count) {
            $this->count = $count;
            $this->dispatch('unread-count', count: $count);
        } else {
            $this->skipRender();
        }
    }

    private function compute(): int
    {
        return UnreadMessages::count(auth()->user());
    }

    public function render()
    {
        return <<<'BLADE'
            <div data-unread="{{ $count }}" class="hidden" aria-hidden="true"></div>
        BLADE;
    }
}
