<?php

namespace App\Support;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Nombre de messages non lus (badge "Messages") : UNE requête légère, mise en cache 30 s.
 * Le cache est vidé dès qu'un message est envoyé ou lu (MessageService, ConversationService).
 */
final class UnreadMessages
{
    public const TTL_SECONDS = 30;

    public static function count(?User $user): int
    {
        if ($user === null) {
            return 0;
        }

        return (int) Cache::remember(self::key($user), self::TTL_SECONDS, fn () => $user->isAdmin()
            ? (int) Conversation::query()->sum('admin_unread_count')
            : (int) Conversation::query()->where('user_id', $user->id)->sum('client_unread_count'));
    }

    /** À appeler quand les compteurs d'une conversation changent. */
    public static function forget(Conversation $conversation): void
    {
        Cache::forget('unread:admin');
        Cache::forget('unread:user:'.$conversation->user_id);
    }

    private static function key(User $user): string
    {
        return $user->isAdmin() ? 'unread:admin' : 'unread:user:'.$user->id;
    }
}
