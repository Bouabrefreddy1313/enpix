<?php

namespace App\Support;

use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * srcset à partir des conversions medialibrary déjà générées (thumb 400 px, card 800 px, large ≤ 1600 px).
 * Le navigateur choisit la plus petite image suffisante pour l'écran (économie de data mobile).
 */
final class ResponsiveImage
{
    /** Conversion => largeur en pixels */
    public const WIDTHS = ['thumb' => 400, 'card' => 800, 'large' => 1600];

    /** Tailles d'affichage d'une carte d'annonce (grille 1 → 4 colonnes). */
    public const CARD_SIZES = '(min-width: 1280px) 300px, (min-width: 1024px) 31vw, (min-width: 640px) 46vw, 92vw';

    public static function srcset(Media $media): string
    {
        return collect(self::WIDTHS)
            ->filter(fn (int $width, string $conversion) => $media->hasGeneratedConversion($conversion))
            ->map(fn (int $width, string $conversion) => \App\Support\MediaUrl::conversion($media, $conversion).' '.$width.'w')
            ->implode(', ');
    }
}
