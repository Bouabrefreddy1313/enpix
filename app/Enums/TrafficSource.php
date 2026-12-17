<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TrafficSource: string
{
    use HasOptions;

    case Direct = 'direct';
    case Facebook = 'facebook';
    case Whatsapp = 'whatsapp';
    case Google = 'google';
    case Instagram = 'instagram';
    case Autre = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::Direct => 'Accès direct',
            self::Facebook => 'Facebook',
            self::Whatsapp => 'WhatsApp',
            self::Google => 'Google',
            self::Instagram => 'Instagram',
            self::Autre => 'Autre',
        };
    }

    /**
     * Déduit la source d'une visite à partir du paramètre utm_source et/ou du referrer.
     */
    public static function detect(?string $referrer, ?string $utmSource = null): self
    {
        $haystack = strtolower(trim(($utmSource ?? '').' '.($referrer ?? '')));

        if ($haystack === '') {
            return self::Direct;
        }

        return match (true) {
            str_contains($haystack, 'facebook') || str_contains($haystack, 'fb.') || str_contains($haystack, 'fbclid') => self::Facebook,
            str_contains($haystack, 'whatsapp') || str_contains($haystack, 'wa.me') => self::Whatsapp,
            str_contains($haystack, 'google') => self::Google,
            str_contains($haystack, 'instagram') => self::Instagram,
            default => self::Autre,
        };
    }
}
