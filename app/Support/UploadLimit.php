<?php

namespace App\Support;

/**
 * Taille maximale qu'un fichier peut réellement avoir à l'envoi, selon la configuration PHP du serveur
 * (upload_max_filesize et post_max_size du php.ini). Au-delà, PHP rejette le fichier avant Laravel :
 * on l'annonce donc à l'admin au lieu d'un « Échec de l'envoi » sans explication.
 */
final class UploadLimit
{
    /** Limite effective du serveur, en octets (null = aucune limite). */
    public static function serverBytes(): ?int
    {
        $limits = array_filter([
            self::toBytes((string) ini_get('upload_max_filesize')),
            self::toBytes((string) ini_get('post_max_size')),
        ], fn (int $bytes) => $bytes > 0);

        return $limits === [] ? null : min($limits);
    }

    /** Taille autorisée : la plus petite entre la limite de l'application ($appKb) et celle du serveur. */
    public static function bytes(int $appKb): int
    {
        $app = $appKb * 1024;
        $server = self::serverBytes();

        return $server === null ? $app : min($app, $server);
    }

    /** Le serveur bloque-t-il des fichiers que l'application accepte ? */
    public static function serverIsBelow(int $appKb): bool
    {
        return self::bytes($appKb) < $appKb * 1024;
    }

    /** "2 Mo", "100 Mo". */
    public static function human(int $bytes): string
    {
        return $bytes >= 1048576
            ? rtrim(rtrim(number_format($bytes / 1048576, 1, ',', ' '), '0'), ',').' Mo'
            : max(1, (int) round($bytes / 1024)).' Ko';
    }

    /** "8M" → 8388608, "512K", "1G", "-1"/"0" → 0 (illimité). */
    public static function toBytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || (int) $value <= 0) {
            return 0;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
