<?php

namespace App\Services;

use App\Models\Property;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Laravel\Facades\Image;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Synchronise la galerie d'une annonce à partir de l'état du formulaire admin.
 *
 * Les éléments de galerie sont identifiés par une clé :
 *  - "media:{id}"  → média déjà enregistré
 *  - "upload:{k}"  → fichier envoyé (TemporaryUploadedFile) en attente
 *
 * La couverture est stockée dans la collection "cover" (fichier unique), les autres
 * photos dans "images". Les conversions (thumb / card / large / poster) sont mises en
 * file d'attente par medialibrary (QUEUE_CONVERSIONS_BY_DEFAULT=true).
 */
class PropertyMediaService
{
    public const MAX_IMAGES = 30;

    public const MAX_VIDEOS = 5;

    /** Plus grand côté conservé pour l'original WebP. */
    public const IMAGE_MAX_SIDE = 2560;

    public const WEBP_QUALITY = 85;

    /**
     * @param  list<string>  $imageOrder
     * @param  array<string, UploadedFile>  $imageUploads
     * @param  list<string>  $videoOrder
     * @param  array<string, UploadedFile>  $videoUploads
     * @param  list<int|string>  $removedMediaIds
     */
    public function sync(
        Property $property,
        array $imageOrder,
        ?string $coverKey,
        array $imageUploads,
        array $videoOrder,
        array $videoUploads,
        array $removedMediaIds,
    ): void {
        // 1. Suppressions : uniquement les médias appartenant réellement à cette annonce
        $owned = $this->ownedMedia($property);
        $owned->whereIn('id', array_map('intval', $removedMediaIds))->each->delete();

        $owned = $this->ownedMedia($property)->keyBy('id');

        // 2. Photos (dans l'ordre choisi)
        $images = $this->resolve($imageOrder, $owned, $imageUploads, fn (UploadedFile $file) => $this->storeImage($property, $file));

        if ($images->isNotEmpty()) {
            $cover = $images->get((string) $coverKey) ?? $images->first();

            foreach ($images as $media) {
                $collection = $media->is($cover) ? 'cover' : 'images';

                if ($media->collection_name !== $collection) {
                    $media->collection_name = $collection;
                    $media->save();
                }
            }

            // Couverture en premier, puis l'ordre de la galerie
            Media::setNewOrder(
                $images->sortBy(fn (Media $m) => $m->is($cover) ? 0 : 1, SORT_REGULAR, false)
                    ->pluck('id')->values()->all()
            );
        }

        // 3. Vidéos
        $videos = $this->resolve($videoOrder, $owned, $videoUploads, fn (UploadedFile $file) => $this->storeVideo($property, $file));

        if ($videos->isNotEmpty()) {
            Media::setNewOrder($videos->pluck('id')->values()->all());
        }
    }

    /**
     * Transforme une liste de clés en médias (en créant ceux qui sont en attente).
     *
     * @return Collection<string, Media>
     */
    private function resolve(array $order, Collection $owned, array $uploads, callable $store): Collection
    {
        $resolved = collect();

        foreach (array_unique($order) as $key) {
            [$kind, $id] = array_pad(explode(':', (string) $key, 2), 2, null);

            $media = match ($kind) {
                'media' => $owned->get((int) $id),
                'upload' => isset($uploads[$id]) ? $store($uploads[$id]) : null,
                default => null,
            };

            if ($media) {
                // Les nouveaux médias sont réindexés sur leur clé "media:{id}" pour le choix de la couverture
                $resolved->put($kind === 'upload' ? $key : 'media:'.$media->id, $media);
            }
        }

        return $resolved;
    }

    /** @return Collection<int, Media> */
    private function ownedMedia(Property $property): Collection
    {
        return Media::query()
            ->where('model_type', $property->getMorphClass())
            ->where('model_id', $property->getKey())
            ->whereIn('collection_name', ['cover', 'images', 'videos'])
            ->get();
    }

    /**
     * Compresse la photo en WebP (orientation EXIF corrigée, métadonnées supprimées,
     * redimensionnée à 2560 px max) puis l'ajoute à la collection "images".
     */
    public function storeImage(Property $property, UploadedFile $file): Media
    {
        $dir = storage_path('app/tmp/webp');
        File::ensureDirectoryExists($dir);
        $webpPath = $dir.'/'.Str::uuid().'.webp';

        Image::decodePath($file->getRealPath())
            ->scaleDown(self::IMAGE_MAX_SIDE, self::IMAGE_MAX_SIDE)
            ->encode(new WebpEncoder(quality: self::WEBP_QUALITY, strip: true))
            ->save($webpPath);

        $media = $property->addMedia($webpPath) // déplacé (pas copié) dans le stockage medialibrary
            ->usingName($this->displayName($file))
            ->usingFileName($property->slug.'-'.Str::lower(Str::random(6)).'.webp')
            ->toMediaCollection('images');

        @unlink($file->getRealPath());

        return $media;
    }

    public function storeVideo(Property $property, UploadedFile $file): Media
    {
        $extension = Str::lower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'mp4');

        return $property->addMedia($file->getRealPath())
            ->usingName($this->displayName($file))
            ->usingFileName($property->slug.'-video-'.Str::lower(Str::random(6)).'.'.$extension)
            ->toMediaCollection('videos');
    }

    private function displayName(UploadedFile $file): string
    {
        return Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 120, '');
    }
}
