<?php

namespace App\Events;

use App\Models\Message;
use App\Support\Chat;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * Nouveau message, diffusé immédiatement (sans queue) sur :
 *  - conversation.{id}  → les écrans de chat ouverts (client et admin)
 *  - admin.inbox        → si le client écrit : boîte de réception + badge admin
 *  - user.{clientId}    → si l'agence répond : badge "Messages" + notification du client
 */
class MessageSent implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Message $message) {}

    /** En mode polling (CHAT_DRIVER=polling), rien n'est diffusé. */
    public function broadcastWhen(): bool
    {
        return Chat::realtime();
    }

    public function broadcastOn(): array
    {
        $conversation = $this->message->conversation;

        return [
            new PrivateChannel('conversation.'.$conversation->id),
            $this->fromClient()
                ? new PrivateChannel('admin.inbox')
                : new PrivateChannel('user.'.$conversation->user_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    /**
     * Données utiles aux notifications (aperçu court) — uniquement sur des canaux privés autorisés.
     */
    public function broadcastWith(): array
    {
        $conversation = $this->message->conversation;
        $property = $conversation->property;

        return [
            'id' => $this->message->id,
            'conversation_id' => $conversation->id,
            'sender_id' => $this->message->sender_id,
            'from_client' => $this->fromClient(),
            'sender_name' => $this->fromClient() ? Str::before((string) $this->message->sender?->name, ' ') : config('app.name'),
            'property_title' => $property?->title,
            'preview' => filled($this->message->body)
                ? Str::limit($this->message->body, 80)
                : ($this->message->type->value === 'image' ? '📷 Photo' : '📎 Fichier'),
        ];
    }

    private function fromClient(): bool
    {
        return $this->message->sender_id === $this->message->conversation->user_id;
    }
}
