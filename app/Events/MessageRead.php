<?php

namespace App\Events;

use App\Support\Chat;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Les messages d'une conversation ont été lus : l'autre partie voit ✓ passer en ✓✓ en direct.
 */
class MessageRead implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $conversationId, public int $readerId) {}

    public function broadcastWhen(): bool
    {
        return Chat::realtime();
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('conversation.'.$this->conversationId)];
    }

    public function broadcastAs(): string
    {
        return 'message.read';
    }

    public function broadcastWith(): array
    {
        return ['conversation_id' => $this->conversationId, 'reader_id' => $this->readerId];
    }
}
