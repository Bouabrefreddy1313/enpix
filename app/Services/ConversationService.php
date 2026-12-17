<?php

namespace App\Services;

use App\Enums\ConversationStatus;
use App\Events\ConversationStarted;
use App\Models\Conversation;
use App\Models\Property;
use App\Models\User;

class ConversationService
{
    /**
     * Ouvre (ou crée) LA conversation entre ce client et ce bien.
     * createOrFirst s'appuie sur l'index unique (property_id, user_id) : pas de doublon même en cas de double clic.
     */
    public function open(User $client, Property $property): Conversation
    {
        $conversation = Conversation::query()->createOrFirst(
            ['property_id' => $property->id, 'user_id' => $client->id],
            ['status' => ConversationStatus::Ouverte],
        );

        if ($conversation->wasRecentlyCreated) {
            rescue(fn () => ConversationStarted::dispatch($conversation->setRelations(['client' => $client, 'property' => $property])), report: true);
        }

        if (! $conversation->isOpen()) {
            $conversation->update(['status' => ConversationStatus::Ouverte]);
        }

        return $conversation;
    }

    public function close(Conversation $conversation): void
    {
        $conversation->update(['status' => ConversationStatus::Fermee]);
    }

    public function reopen(Conversation $conversation): void
    {
        $conversation->update(['status' => ConversationStatus::Ouverte]);
    }

    /** Remet la conversation en "non lue" pour l'agence (au moins 1), sans toucher aux accusés de lecture du client. */
    public function markUnreadForAgency(Conversation $conversation): void
    {
        $unreadFromClient = $conversation->messages()
            ->where('sender_id', $conversation->user_id)
            ->whereNull('read_at')
            ->count();

        $conversation->forceFill(['admin_unread_count' => max(1, $unreadFromClient)])->saveQuietly();
        \App\Support\UnreadMessages::forget($conversation);
    }
}
