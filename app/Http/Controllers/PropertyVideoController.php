<?php

namespace App\Http\Controllers;

use App\Models\Property;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Lecture des vidéos d'annonces avec prise en charge des requêtes partielles (Range → 206).
 *
 * Utilisé uniquement hors production (voir App\Support\MediaUrl::video) : le serveur de développement
 * "php artisan serve" ignore l'en-tête Range, or Safari / iPhone refuse de lire une vidéo sans lui.
 * En production, Nginx ou Apache servent directement /storage et gèrent Range eux-mêmes.
 */
class PropertyVideoController extends Controller
{
    public function __invoke(Media $media): BinaryFileResponse
    {
        abort_unless($media->collection_name === 'videos' && $media->model_type === (new Property)->getMorphClass(), 404);

        $property = Property::query()->find($media->model_id);
        abort_unless($property && ($property->isPubliclyVisible() || auth()->user()?->isAdmin()), 404);

        $path = $media->getPath();
        abort_unless(is_file($path), 404);

        // BinaryFileResponse gère Range / If-Range et répond 206 avec le morceau demandé
        return response()->file($path, [
            'Content-Type' => $media->mime_type ?: 'video/mp4',
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
