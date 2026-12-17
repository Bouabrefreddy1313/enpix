<?php

namespace App\Support;

/**
 * Détecte et masque les coordonnées dans le texte saisi par un vendeur (titre, description) :
 * numéros de téléphone (ivoiriens ou non, écrits avec espaces, points, tirets…), e-mails,
 * liens WhatsApp et adresses web.
 *
 * Règle d'or : un client ne doit jamais pouvoir contacter un vendeur directement.
 */
final class ContactScrubber
{
    public const MASK = '[coordonnées masquées]';

    /** Expressions, de la plus spécifique à la plus générale. */
    private const PATTERNS = [
        // Liens WhatsApp : wa.me/225…, api.whatsapp.com, chat.whatsapp.com
        'whatsapp' => '~(?:https?://)?(?:www\.)?(?:wa\.me|(?:api|chat)\.whatsapp\.com)/\S*~iu',
        // E-mails, y compris "nom [at] domaine [dot] com"
        'email' => '~[\p{L}0-9._%+-]+\s*(?:@|\[at\]|\(at\)|\sat\s)\s*[\p{L}0-9.-]+\s*(?:\.|\[dot\]|\(dot\)|\sdot\s)\s*[a-z]{2,}~iu',
        // Adresses web : http(s)://…, www.…, ou domaine.tld (ci, com, net…)
        'url' => '~(?:https?://\S+|www\.\S+|\b[\p{L}0-9-]+\.(?:ci|com|net|org|info|biz|fr|me|io|co|site|online|store)\b(?:/\S*)?)~iu',
        // Téléphones : +225 / 00225 facultatif, puis 8 à 10 chiffres séparés ou non (espaces, points, tirets, /)
        'phone' => '~(?:(?:\+|00)\s*225[\s.\-/]*)?(?:\(?\d\)?[\s.\-/]*){8,12}(?<=\d)~u',
    ];

    /**
     * Coordonnées trouvées dans le texte.
     *
     * @return list<array{type: string, value: string}>
     */
    public static function detect(?string $text): array
    {
        $found = [];
        $remaining = (string) $text;

        foreach (self::PATTERNS as $type => $pattern) {
            if (preg_match_all($pattern, $remaining, $matches)) {
                foreach ($matches[0] as $value) {
                    $value = trim($value);

                    if ($type === 'phone' && ! self::isPhone($value)) {
                        continue;
                    }

                    $found[] = ['type' => $type, 'value' => $value];
                    $remaining = str_replace($value, ' ', $remaining);
                }
            }
        }

        return $found;
    }

    public static function contains(?string $text): bool
    {
        return self::detect($text) !== [];
    }

    /** Texte avec les coordonnées remplacées par « [coordonnées masquées] ». */
    public static function scrub(?string $text): string
    {
        $text = (string) $text;

        foreach (self::detect($text) as $match) {
            $text = str_replace($match['value'], self::MASK, $text);
        }

        return $text;
    }

    /**
     * Évite les faux positifs : un prix ("150 000 000"), une surface ou une année ne sont pas des numéros.
     * On retient les suites de 8 à 13 chiffres qui ressemblent à un numéro ivoirien ou international.
     */
    private static function isPhone(string $value): bool
    {
        $digits = preg_replace('/\D/', '', $value);

        // Indicatif ivoirien explicite (+225, 00225, 225) suivi de 8 à 10 chiffres
        if (preg_match('/^(?:00)?225\d{8,10}$/', $digits)) {
            return true;
        }

        $length = strlen($digits);

        if ($length < 8 || $length > 13) {
            return false;
        }

        // Format international (+33…, +1…)
        if (str_starts_with(trim($value), '+')) {
            return true;
        }

        // Numéros ivoiriens à 10 chiffres (01, 05, 07 mobiles ; 21, 25, 27 fixes) ou anciens à 8 chiffres
        if (preg_match('/^(?:01|05|07|21|25|27)\d{8}$/', $digits)) {
            return true;
        }

        if ($length === 8 && preg_match('/^(?:0[1-9]|[2-8]\d)\d{6}$/', $digits)) {
            // 8 chiffres groupés par 2 (« 07 08 12 34 ») : format de numéro, pas de montant
            return (bool) preg_match('/^\d{2}([\s.\-\/])\d{2}\1\d{2}\1\d{2}$/', trim($value));
        }

        return false;
    }
}
