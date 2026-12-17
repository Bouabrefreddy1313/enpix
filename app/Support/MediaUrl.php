<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\FileNamer\DefaultFileNamer;
use Spatie\MediaLibrary\Support\PathGenerator\DefaultPathGenerator;
use Spatie\MediaLibrary\Support\UrlGenerator\DefaultUrlGenerator;

/**
 * URL des fichiers medialibrary SANS passer par $media->getUrl().
 *
 * getUrl() reconstruit toutes les conversions du modèle à chaque appel (≈ 4,7 ms) : sur une page
 * de 12 cartes avec srcset, cela représentait plus d'une seconde de calcul. Ici l'URL est construite
 * directement selon les conventions par défaut de medialibrary (identique au résultat de getUrl()) ;
 * si la configuration utilise d'autres générateurs, on revient à getUrl() par sécurité.
 */
final class MediaUrl
{
    /** Format de sortie des conversions (voir Property::registerMediaConversions). */
    private const FORMATS = ['og' => 'jpg'];

    private const DEFAULT_FORMAT = 'webp';

    private static ?bool $defaults = null;

    public static function original(Media $media): string
    {
        if (! self::usesDefaults()) {
            return $media->getUrl();
        }

        return Storage::disk($media->disk)->url(self::basePath($media).'/'.$media->file_name);
    }

    /**
     * URL de lecture d'une vidéo. Hors production, elle passe par une route qui gère les requêtes
     * partielles (Range), indispensables à Safari / iPhone et absentes de "php artisan serve".
     */
    public static function video(Media $media): string
    {
        return app()->isProduction() ? self::original($media) : route('properties.video', $media);
    }

    /** URL d'une conversion si elle a été générée, sinon de l'original. */
    public static function conversion(Media $media, string $conversion): string
    {
        if (! $media->hasGeneratedConversion($conversion)) {
            return self::original($media);
        }

        $url = fn () => Storage::disk($media->conversions_disk ?: $media->disk)->url(self::conversionPath($media, $conversion));

        if (! self::usesDefaults()) {
            // Poster capturé par le navigateur : conversion non déclarée à medialibrary, chemin par défaut
            return rescue(fn () => $media->getUrl($conversion), $url, report: false);
        }

        return $url();
    }

    /**
     * Chemin (relatif au disque) du fichier d'une conversion, selon la convention de medialibrary :
     * "{id}/conversions/{nom}-{conversion}.{format}". Sert aussi à écrire le poster capturé par le navigateur.
     */
    public static function conversionPath(Media $media, string $conversion): string
    {
        $name = pathinfo($media->file_name, PATHINFO_FILENAME).'-'.$conversion.'.'.(self::FORMATS[$conversion] ?? self::DEFAULT_FORMAT);

        return self::basePath($media).'/conversions/'.$name;
    }

    /** Première conversion disponible parmi la liste (comme getAvailableUrl), sinon l'original. */
    public static function available(Media $media, array $conversions): string
    {
        foreach ($conversions as $conversion) {
            if ($media->hasGeneratedConversion($conversion)) {
                return self::conversion($media, $conversion);
            }
        }

        return self::original($media);
    }

    private static function basePath(Media $media): string
    {
        $prefix = (string) config('media-library.prefix', '');

        return $prefix !== '' ? $prefix.'/'.$media->getKey() : (string) $media->getKey();
    }

    private static function usesDefaults(): bool
    {
        return self::$defaults ??= config('media-library.path_generator') === DefaultPathGenerator::class
            && config('media-library.file_namer') === DefaultFileNamer::class
            && config('media-library.url_generator') === DefaultUrlGenerator::class
            && ! config('media-library.version_urls');
    }
}
