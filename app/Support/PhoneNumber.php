<?php

namespace App\Support;

/**
 * Numéros ivoiriens (10 chiffres depuis 2021) : mobiles 01 / 05 / 07, fixes 21 / 25 / 27.
 * Format de stockage (E.164) : "+2250708123456". Affichage : "+225 07 08 12 34 56".
 */
final class PhoneNumber
{
    /** Mobiles et fixes. */
    private const PATTERN = '/^(01|05|07|21|25|27)\d{8}$/';

    /** Mobiles uniquement (inscription) : 01, 05 ou 07 suivi de 8 chiffres. */
    private const MOBILE_PATTERN = '/^(01|05|07)\d{8}$/';

    /**
     * Les 10 chiffres nationaux ("0708123456"), quel que soit le format saisi :
     * "07 08 12 34 56", "0708123456", "+225 07 08…", "00225 07…". Null si invalide.
     */
    public static function digits(?string $input, bool $mobileOnly = false): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $input);

        if (str_starts_with($digits, '00225')) {
            $digits = substr($digits, 5);
        } elseif (str_starts_with($digits, '225') && strlen($digits) === 13) {
            $digits = substr($digits, 3);
        }

        return preg_match($mobileOnly ? self::MOBILE_PATTERN : self::PATTERN, $digits) ? $digits : null;
    }

    /** Numéro normalisé pour le stockage ("+2250708123456"), ou null s'il n'est pas valide. */
    public static function normalize(?string $input, bool $mobileOnly = false): ?string
    {
        $digits = self::digits($input, $mobileOnly);

        return $digits === null ? null : '+225'.$digits;
    }

    /** "+225 07 08 12 34 56" — pour l'affichage. Renvoie la valeur telle quelle si elle n'est pas reconnue. */
    public static function format(?string $phone): string
    {
        $digits = self::digits($phone);

        return $digits === null ? (string) $phone : '+225 '.implode(' ', str_split($digits, 2));
    }

    /** "07 08 12 34 56" — pour pré-remplir un champ de saisie. */
    public static function national(?string $phone): string
    {
        $digits = self::digits($phone);

        return $digits === null ? (string) $phone : implode(' ', str_split($digits, 2));
    }

    /** "+2250708123456" — pour les liens tel: et wa.me. */
    public static function e164(string $phone): string
    {
        return '+'.preg_replace('/\D/', '', $phone);
    }

    /** La saisie ressemble-t-elle à un numéro (et non à un e-mail) ? */
    public static function looksLikePhone(string $input): bool
    {
        return ! str_contains($input, '@') && preg_match('/^[\d\s+().-]{8,}$/', trim($input)) === 1;
    }
}
