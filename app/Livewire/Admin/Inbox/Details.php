<?php

namespace App\Livewire\Admin\Inbox;

use App\Enums\PropertyStatus;
use App\Models\ClientNote;
use App\Models\Conversation;
use App\Services\ConversationService;
use App\Services\PropertyService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Panneau d'infos de la boîte de réception : fiche client, fiche du bien, note interne, actions.
 */
class Details extends Component
{
    public Conversation $conversation;

    /** Note interne privée sur le client (enregistrée à la sortie du champ). */
    public string $note = '';

    public string $propertyStatus = '';

    public ?string $noteSavedAt = null;

    public function mount(Conversation $conversation): void
    {
        $this->authorize('manage', $conversation);

        $this->conversation = $conversation;
        $this->note = (string) $conversation->client?->clientNote?->body;
        $this->propertyStatus = (string) $conversation->property?->status?->value;
    }

    public function placeholder()
    {
        return view('livewire.placeholders.block', ['class' => 'space-y-3 p-3', 'height' => 'h-96']);
    }

    #[Computed]
    public function otherConversations(): Collection
    {
        return Conversation::query()
            ->where('user_id', $this->conversation->user_id)
            ->where('type', $this->conversation->type)
            ->whereKeyNot($this->conversation->id)
            ->with(['property' => fn ($q) => $q->select('id', 'title', 'reference', 'deleted_at')])
            ->inboxOrder()
            ->get();
    }

    /* ======================== Note interne ======================== */

    public function updatedNote(): void
    {
        $this->authorize('upsert', ClientNote::class);
        $this->validate(['note' => ['nullable', 'string', 'max:5000']], [], ['note' => 'note']);

        ClientNote::query()->updateOrCreate(
            ['user_id' => $this->conversation->user_id],
            ['body' => trim($this->note) ?: null, 'updated_by' => auth()->id()],
        );

        $this->noteSavedAt = now()->format('H:i');
    }

    /* ======================== Statut du bien ======================== */

    public function updatedPropertyStatus(): void
    {
        $service = app(PropertyService::class);
        $property = $this->conversation->property;
        $status = PropertyStatus::tryFrom($this->propertyStatus);

        if (! $property || ! $status) {
            return;
        }

        $this->authorize('update', $property);
        $service->changeStatus($property, $status);

        $this->dispatch('toast', message: "{$property->reference} : statut « {$status->label()} ».");
    }

    /* ======================== Conversation ======================== */

    public function close(ConversationService $service): void
    {
        $this->authorize('manage', $this->conversation);
        $service->close($this->conversation);
        $this->afterStatusChange('Conversation fermée. Le client ne peut plus écrire.');
    }

    public function reopen(ConversationService $service): void
    {
        $this->authorize('manage', $this->conversation);
        $service->reopen($this->conversation);
        $this->afterStatusChange('Conversation rouverte.');
    }

    public function markUnread(ConversationService $service): void
    {
        $this->authorize('manage', $this->conversation);
        $service->markUnreadForAgency($this->conversation);

        $this->dispatch('unread-changed');
        $this->dispatch('conversation-marked-unread');
        $this->dispatch('toast', message: 'Conversation marquée comme non lue.', type: 'info');
    }

    private function afterStatusChange(string $message): void
    {
        $this->conversation->refresh();
        $this->dispatch('conversation-status-changed');
        $this->dispatch('conversation-updated', id: $this->conversation->id);
        $this->dispatch('toast', message: $message);
    }

    public function render()
    {
        $property = $this->conversation->property;
        $owner = $property?->owner()->with('sellerProfile')->first();

        return view('livewire.admin.inbox.details', [
            'client' => $this->conversation->client,
            'property' => $property,
            // Vendeur du bien : visible UNIQUEMENT par l'admin (jamais par le client)
            'seller' => $owner?->isSeller() ? $owner : null,
            'isSellerThread' => $this->conversation->isWithSeller(),
        ]);
    }
}
