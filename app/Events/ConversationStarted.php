<?php

namespace App\Events;

use App\Models\Conversation;
use App\Support\Chat;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * Un client vient d'ouvrir une nouvelle conversation à propos d'un bien → boîte de réception admin.
 */
class ConversationStarted implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Conversation $conversation) {}

    public function broadcastWhen(): bool
    {
        return Chat::realtime();
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('admin.inbox')];
    }

    public function broadcastAs(): string
    {
        return 'conversation.started';
    }

    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversation->id,
            'client_name' => Str::before((string) $this->conversation->client?->name, ' '),
            'property_title' => $this->conversation->property?->title,
        ];
    }
}
