<?php

namespace App\Livewire\Concerns;

use App\Services\MessageService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Logique commune aux écrans de chat (client : Conversations\Show, admin : Admin\Inbox\Chat).
 * Le composant doit déclarer : public Conversation $conversation; et utiliser WithFileUploads.
 */
trait InteractsWithChat
{
    public const PAGE_SIZE = 30;

    /** Nombre de messages affichés (augmente en remontant dans l'historique). */
    public int $limit = self::PAGE_SIZE;

    public ?TemporaryUploadedFile $attachment = null;

    /* ======================== Temps réel (Reverb) ======================== */

    #[On('echo-private:conversation.{conversation.id},.message.sent')]
    public function onMessageSent(array $payload = []): void
    {
        if (($payload['sender_id'] ?? null) !== auth()->id()) {
            $this->readIncoming();
            $this->dispatch('chat-received');
        }

        $this->refreshThread();
    }

    #[On('echo-private:conversation.{conversation.id},.message.read')]
    public function onMessageRead(array $payload = []): void
    {
        if (($payload['reader_id'] ?? null) !== auth()->id()) {
            $this->refreshThread(); // ✓ → ✓✓
        }
    }

    /**
     * Rafraîchissement par wire:poll : toutes les 5 s en mode polling, toutes les 60 s en mode reverb
     * (filet de sécurité). Ne re-rend la vue que s'il y a du nouveau.
     */
    public function poll(): void
    {
        $latest = $this->conversation->messages()->max('id');
        $unreadMine = $this->conversation->messages()->where('sender_id', auth()->id())->whereNull('read_at')->count();

        if ($latest === $this->messages->last()?->id && $unreadMine === $this->messages->where('sender_id', auth()->id())->whereNull('read_at')->count()) {
            $this->skipRender();

            return;
        }

        $this->readIncoming();
        $this->refreshThread();
        $this->dispatch('chat-received');
    }

    /** Marque les messages reçus comme lus et met à jour les badges / la liste. */
    protected function readIncoming(): void
    {
        if (app(MessageService::class)->markAsRead($this->conversation, auth()->user()) > 0) {
            $this->dispatch('unread-changed');
        }
    }

    protected function refreshThread(): void
    {
        unset($this->messages, $this->hasOlder);
        $this->conversation->refresh();
    }

    /* ======================== Historique ======================== */

    /** @return Collection<int, \App\Models\Message> du plus ancien au plus récent (+1 témoin s'il en reste) */
    #[Computed]
    public function messages(): Collection
    {
        return $this->conversation->messages()
            ->with('media')
            ->latest('id')
            ->take($this->limit + 1)
            ->get()
            ->reverse()
            ->values();
    }

    #[Computed]
    public function hasOlder(): bool
    {
        return $this->messages->count() > $this->limit;
    }

    public function loadOlder(): void
    {
        if ($this->hasOlder) {
            $this->limit += self::PAGE_SIZE;
            unset($this->messages, $this->hasOlder);
        }
    }

    /* ======================== Envoi ======================== */

    public function updatedAttachment(): void
    {
        $validator = Validator::make(['attachment' => $this->attachment], [
            'attachment' => ['bail', 'file', 'max:'.config('immo.media.attachment_max_kb'), 'extensions:jpg,jpeg,png,webp,pdf,doc,docx', 'mimetypes:'.implode(',', config('immo.media.attachment_mimes')),
                new \App\Rules\RealFileType(\App\Rules\RealFileType::IMAGES + \App\Rules\RealFileType::DOCUMENTS)],
        ], [
            'attachment.mimetypes' => 'Format non accepté : image (JPG, PNG, WebP) ou document (PDF, Word).',
            'attachment.extensions' => 'Format non accepté : image (JPG, PNG, WebP) ou document (PDF, Word).',
            'attachment.max' => 'Fichier trop lourd : 10 Mo maximum.',
            'attachment.max' => 'Fichier trop lourd : 10 Mo maximum.',
        ]);

        if ($validator->fails()) {
            $this->attachment = null;
            $this->dispatch('attachment-rejected');
            $this->dispatch('toast', message: $validator->errors()->first('attachment'), type: 'error');
        }
    }

    public function removeAttachment(): void
    {
        $this->attachment = null;
    }

    /**
     * Le texte est passé en paramètre (et non via wire:model) pour l'envoi optimiste côté Alpine.
     *
     * @return bool true si le message a été enregistré
     */
    public function send(string $body = ''): bool
    {
        $this->authorize('reply', $this->conversation);

        $body = trim($body);
        if ($body === '' && $this->attachment === null) {
            return false;
        }

        if (mb_strlen($body) > MessageService::MAX_LENGTH) {
            $this->dispatch('toast', message: 'Message trop long (2 000 caractères maximum).', type: 'error');

            return false;
        }

        if (! RateLimiter::attempt('chat:'.auth()->id(), 20, fn () => true, 60)) {
            $this->dispatch('toast', message: 'Vous envoyez trop de messages. Patientez une minute.', type: 'warning');

            return false;
        }

        app(MessageService::class)->send($this->conversation, auth()->user(), $body, $this->attachment);

        $this->attachment = null;
        $this->afterSend();

        return true;
    }

    protected function afterSend(): void
    {
        $this->refreshThread();
        $this->dispatch('chat-sent');
        $this->dispatch('conversation-updated', id: $this->conversation->id);
    }
}
