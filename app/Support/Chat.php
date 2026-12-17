<?php

namespace App\Support;

/**
 * Accès centralisé au mode de messagerie (CHAT_DRIVER=reverb|polling).
 */
final class Chat
{
    public static function realtime(): bool
    {
        return config('chat.driver') === 'reverb';
    }

    public static function polling(): bool
    {
        return ! self::realtime();
    }

    /** Attribut wire:poll à poser sur un élément (vide en mode temps réel, sauf filet de sécurité). */
    public static function pollAttribute(string $action, string $kind = 'chat', ?int $realtimeFallbackSeconds = null): string
    {
        if (self::polling()) {
            return sprintf('wire:poll.visible.%ds="%s"', config('chat.poll.'.$kind), $action);
        }

        return $realtimeFallbackSeconds ? sprintf('wire:poll.visible.%ds="%s"', $realtimeFallbackSeconds, $action) : '';
    }
}
