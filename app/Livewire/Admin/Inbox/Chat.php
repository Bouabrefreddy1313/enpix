<?php

namespace App\Livewire\Admin\Inbox;

use App\Livewire\Concerns\InteractsWithChat;
use App\Models\Conversation;
use App\Models\QuickReply;
use App\Services\MessageService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Chat central de la boîte de réception admin (agence à droite, en bleu).
 * Envoi, historique et temps réel : voir InteractsWithChat.
 */
class Chat extends Component
{
    use InteractsWithChat, WithFileUploads;

    public Conversation $conversation;

    public function mount(Conversation $conversation): void
    {
        $this->authorize('viewAny', Conversation::class);

        $this->conversation = $conversation;
        $this->readIncoming();
    }

    /** Statut modifié depuis le panneau d'infos (fermée / rouverte). */
    #[On('conversation-status-changed')]
    public function onStatusChanged(): void
    {
        $this->conversation->refresh();
    }

    /* ======================== Réponses rapides ======================== */

    #[Computed]
    public function quickReplies(): Collection
    {
        return QuickReply::query()->ordered()->get(['id', 'body']);
    }

    public function saveQuickReply(string $body): void
    {
        $this->authorize('create', QuickReply::class);

        $body = trim($body);
        if (mb_strlen($body) < 3 || mb_strlen($body) > 1000) {
            $this->dispatch('toast', message: 'Une réponse rapide fait entre 3 et 1 000 caractères.', type: 'error');

            return;
        }

        if (QuickReply::query()->where('body', $body)->exists()) {
            $this->dispatch('toast', message: 'Cette réponse rapide existe déjà.', type: 'info');

            return;
        }

        QuickReply::create([
            'body' => $body,
            'position' => (int) QuickReply::query()->max('position') + 1,
            'created_by' => auth()->id(),
        ]);

        unset($this->quickReplies);
        $this->dispatch('toast', message: 'Réponse rapide enregistrée.');
    }

    public function deleteQuickReply(int $id): void
    {
        $reply = QuickReply::query()->findOrFail($id);
        $this->authorize('delete', $reply);

        $reply->delete();
        unset($this->quickReplies);
    }

    /* ======================== Photos du bien ======================== */

    /** @return list<array{id: int, thumb: string}> */
    #[Computed]
    public function propertyPhotos(): array
    {
        $property = $this->conversation->property;

        if (! $property) {
            return [];
        }

        return $property->media()
            ->whereIn('collection_name', ['cover', 'images'])
            ->orderByRaw("case when collection_name = 'cover' then 0 else 1 end")
            ->orderBy('order_column')
            ->get()
            ->map(fn ($m) => ['id' => $m->id, 'thumb' => \App\Support\MediaUrl::available($m, ['thumb'])])
            ->all();
    }

    /** @param  list<int>  $ids */
    public function sendPropertyPhotos(array $ids, MessageService $messages): void
    {
        $this->authorize('reply', $this->conversation);

        $sent = $messages->sendPropertyPhotos($this->conversation, auth()->user(), $ids);

        if ($sent === 0) {
            $this->dispatch('toast', message: 'Sélectionnez au moins une photo.', type: 'warning');

            return;
        }

        $this->dispatch('close-modal', name: 'property-photos');
        $this->dispatch('toast', message: $sent > 1 ? "{$sent} photos envoyées." : 'Photo envoyée.');
        $this->afterSend();
    }

    public function render()
    {
        return view('livewire.admin.inbox.chat', [
            'client' => $this->conversation->client,
            'property' => $this->conversation->property,
        ]);
    }
}
