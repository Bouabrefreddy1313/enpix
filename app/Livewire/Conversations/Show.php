<?php

namespace App\Livewire\Conversations;

use App\Livewire\Concerns\InteractsWithChat;
use App\Models\Conversation;
use App\Models\User;
use App\Services\MessageService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * /messages/{conversation} — écran de chat (client ↔ agence) à propos d'un bien.
 * Envoi, historique et temps réel : voir InteractsWithChat.
 */
#[Layout('layouts::app-mobile')]
class Show extends Component
{
    use InteractsWithChat, WithFileUploads;

    public const QUICK_REPLIES = [
        'Est-ce toujours disponible ?',
        'Peut-on visiter ?',
        'Le prix est-il négociable ?',
    ];

    public Conversation $conversation;

    public function mount(Conversation $conversation, MessageService $messages): void
    {
        $this->authorize('view', $conversation);

        $this->conversation = $conversation;
        $messages->markAsRead($conversation, auth()->user());
    }

    /** L'agence est "en ligne" si un admin a été actif dans les 5 dernières minutes. */
    #[Computed(persist: true, seconds: 60)]
    public function agencyLastSeen(): ?string
    {
        return User::role(User::ROLE_ADMIN)->max('last_seen_at');
    }

    protected function agencyOnline(): bool
    {
        return $this->agencyLastSeen !== null && now()->subMinutes(5)->lte($this->agencyLastSeen);
    }

    #[Computed]
    public function isFirstMessage(): bool
    {
        return ! $this->conversation->messages()->where('sender_id', auth()->id())->exists();
    }

    public function render()
    {
        $property = $this->conversation->property;

        return view('livewire.conversations.show', [
            'property' => $property,
            'agencyOnline' => $this->agencyOnline(),
        ])
            ->title('Discussion – '.($property?->title ?? 'Annonce'))
            ->layoutData(['immersive' => true]);
    }
}
