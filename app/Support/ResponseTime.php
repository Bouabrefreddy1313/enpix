<?php

namespace App\Support;

use App\Enums\ConversationType;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Délai MÉDIAN de première réponse de l'agence sur les 30 derniers jours (messagerie client ↔ agence) :
 * entre le premier message du client et la première réponse humaine (hors réponses automatiques).
 * Mis en cache 1 h ; affiché près du bouton « Discuter » (« Répond généralement en 15 min »).
 */
final class ResponseTime
{
    public const MIN_SAMPLES = 3;

    public static function medianMinutes(): ?int
    {
        return Cache::remember('chat:response-median', 3600, function () {
            $adminIds = User::role(User::ROLE_ADMIN)->pluck('id')->all();

            $messages = Message::query()
                ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                ->where('conversations.type', ConversationType::ClientAdmin->value)
                ->where('messages.created_at', '>=', now()->subDays(30))
                ->where('messages.is_automatic', false)
                ->orderBy('messages.id')
                ->limit(5000)
                ->get(['messages.conversation_id', 'messages.sender_id', 'messages.created_at']);

            $delays = [];
            foreach ($messages->groupBy('conversation_id') as $thread) {
                $first = $thread->first(fn ($m) => ! in_array($m->sender_id, $adminIds, true));
                $reply = $first ? $thread->first(fn ($m) => in_array($m->sender_id, $adminIds, true) && $m->created_at->gte($first->created_at)) : null;
                if ($reply) {
                    $delays[] = $first->created_at->diffInMinutes($reply->created_at);
                }
            }

            if (count($delays) < self::MIN_SAMPLES) {
                return null;
            }

            sort($delays);
            $n = count($delays);

            return (int) round($n % 2 ? $delays[intdiv($n, 2)] : ($delays[$n / 2 - 1] + $delays[$n / 2]) / 2);
        });
    }

    /** « Répond généralement en 15 min » / « en 2 h » / « dans la journée » ; null s'il n'y a pas assez de données. */
    public static function label(): ?string
    {
        $m = self::medianMinutes();

        return match (true) {
            $m === null => null,
            $m < 5 => 'Répond généralement en quelques minutes',
            $m < 60 => 'Répond généralement en '.(int) (ceil($m / 5) * 5).' min',
            $m < 24 * 60 => 'Répond généralement en '.(int) round($m / 60).' h',
            default => 'Répond généralement dans la journée',
        };
    }
}
