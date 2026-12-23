<?php

namespace App\Services;

use App\Models\Property;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use App\Support\MediaUrl;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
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
 * photos dans "images". Les conversions (thumb / card / large) sont mises en
 * file d'attente par medialibrary (QUEUE_CONVERSIONS_BY_DEFAULT=true).
 *
 * Miniature des vidéos ("poster") : image capturée par le navigateur de l'admin à l'envoi
 * (aucun ffmpeg requis), enregistrée comme conversion "poster" de la vidéo.
 */
class PropertyMediaService
{
    public const MAX_IMAGES = 30;

    public const MAX_VIDEOS = 5;

    /** Plus grand côté conservé pour l'original WebP. */
    public const IMAGE_MAX_SIDE = 2560;

    public const WEBP_QUALITY = 85;

    /** Plus grand côté de la miniature d'une vidéo. */
    public const POSTER_MAX_SIDE = 1280;

    /**
     * @param  list<string>  $imageOrder
     * @param  array<string, UploadedFile>  $imageUploads
     * @param  list<string>  $videoOrder
     * @param  array<string, UploadedFile>  $videoUploads
     * @param  list<int|string>  $removedMediaIds
     * @param  array<string, UploadedFile>  $videoPosters  miniatures capturées (même clé que la vidéo)
     * @param  array<string, ?string>  $captions  légende de chaque photo (clé de galerie => clé de config('location.photo_captions'))
     * @param  array<string, ?string>  $alts  texte alternatif personnalisé (clé de galerie => texte)
     */
    public function sync(
        Property $property,
        array $imageOrder,
        ?string $coverKey,
        array $imageUploads,
        array $videoOrder,
        array $videoUploads,
        array $removedMediaIds,
        array $videoPosters = [],
        array $captions = [],
        array $alts = [],
    ): void {
        // 1. Suppressions : uniquement les médias appartenant réellement à cette annonce
        $owned = $this->ownedMedia($property);
        $owned->whereIn('id', array_map('intval', $removedMediaIds))->each->delete();

        $owned = $this->ownedMedia($property)->keyBy('id');

        // 2. Photos (dans l'ordre choisi)
        $number = $owned->whereIn('collection_name', ['cover', 'images'])->count();
        $images = $this->resolve($imageOrder, $owned, $imageUploads, function (UploadedFile $file) use ($property, &$number) {
            return $this->storeImage($property, $file, number: ++$number);
        });

        // Légendes et textes alternatifs (SEO + accessibilité) : clés de galerie "media:{id}" / "upload:{clé}"
        $allowed = array_keys((array) config('location.photo_captions'));
        foreach ($images as $key => $media) {
            $values = [];
            if (array_key_exists($key, $captions)) {
                $values['caption'] = in_array($captions[$key], $allowed, true) ? $captions[$key] : null;
            }
            if (array_key_exists($key, $alts)) {
                $values['alt'] = mb_substr(trim(strip_tags((string) $alts[$key])), 0, 150) ?: null;
            }

            $changed = false;
            foreach ($values as $prop => $value) {
                if (($media->getCustomProperty($prop) ?: null) !== $value) {
                    $value === null ? $media->forgetCustomProperty($prop) : $media->setCustomProperty($prop, $value);
                    $changed = true;
                }
            }
            if ($changed) {
                $media->save();
            }
        }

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
        $videos = $this->resolve($videoOrder, $owned, $videoUploads, fn (UploadedFile $file, string $key) => $this->storeVideo($property, $file, $videoPosters[$key] ?? null));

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
                'upload' => isset($uploads[$id]) ? $store($uploads[$id], (string) $id) : null,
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
    private function ownedMedia(Property $property, bool $withPending = false): Collection
    {
        return Media::query()
            ->where('model_type', $property->getMorphClass())
            ->where('model_id', $property->getKey())
            ->whereIn('collection_name', $withPending
                ? ['cover', 'images', 'videos', 'pending_images', 'pending_videos']
                : ['cover', 'images', 'videos'])
            ->get();
    }

    /**
     * Compresse la photo en WebP (orientation EXIF corrigée, métadonnées supprimées,
     * redimensionnée à 2560 px max) puis l'ajoute à la collection "images".
     */
    public function storeImage(Property $property, UploadedFile $file, string $collection = 'images', array $customProperties = [], ?int $number = null): Media
    {
        // Empreinte du fichier d'origine : repère les photos identiques (doublons) lors de la validation
        $sha1 = sha1_file($file->getRealPath()) ?: null;

        $dir = storage_path('app/tmp/webp');
        File::ensureDirectoryExists($dir);
        $webpPath = $dir.'/'.Str::uuid().'.webp';

        $image = Image::decodePath($file->getRealPath())->scaleDown(self::IMAGE_MAX_SIDE, self::IMAGE_MAX_SIDE);
        $size = ['width' => $image->width(), 'height' => $image->height()];
        $image->encode(new WebpEncoder(quality: self::WEBP_QUALITY, strip: true))->save($webpPath);

        // Nom de fichier SEO : appartement-3-pieces-cocody-angre-1.webp (chaque média a son propre dossier)
        $number ??= $property->media()->whereIn('collection_name', ['cover', 'images', 'pending_images'])->count() + 1;

        $media = $property->addMedia($webpPath) // déplacé (pas copié) dans le stockage medialibrary
            ->usingName($this->displayName($file))
            ->usingFileName(Str::limit($property->seoSlug(), 90, '').'-'.$number.'.webp')
            ->withCustomProperties(array_filter(['sha1' => $sha1]) + $size + $customProperties)
            ->toMediaCollection($collection);

        @unlink($file->getRealPath());

        return $media;
    }

    public function storeVideo(Property $property, UploadedFile $file, ?UploadedFile $poster = null, string $collection = 'videos', array $customProperties = []): Media
    {
        $extension = Str::lower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'mp4');

        $media = $property->addMedia($file->getRealPath())
            ->usingName($this->displayName($file))
            ->usingFileName($property->slug.'-video-'.Str::lower(Str::random(6)).'.'.$extension)
            // Avec une miniature du navigateur, pas d'extraction ffmpeg (voir Property::registerMediaConversions)
            ->withCustomProperties(($poster ? ['poster_from_browser' => true] : []) + $customProperties)
            ->toMediaCollection($collection);

        if ($poster) {
            rescue(fn () => $this->storeVideoPoster($media, $poster), report: true);
        }

        return $media;
    }

    /**
     * Enregistre l'image capturée comme conversion "poster" de la vidéo :
     * WebP, 1280 px max, métadonnées supprimées. Les pages l'utilisent comme miniature.
     */
    public function storeVideoPoster(Media $media, UploadedFile $poster): void
    {
        $encoded = Image::decodePath($poster->getRealPath())
            ->scaleDown(self::POSTER_MAX_SIDE, self::POSTER_MAX_SIDE)
            ->encode(new WebpEncoder(quality: 80, strip: true));

        Storage::disk($media->conversions_disk ?: $media->disk)
            ->put(MediaUrl::conversionPath($media, 'poster'), (string) $encoded);

        $media->markAsConversionGenerated('poster');

        @unlink($poster->getRealPath());
    }

    /* =========================================================
     |  Modifications d'une annonce publiée (vendeur) : médias en attente
     | ========================================================= */

    /**
     * Enregistre les nouveaux fichiers dans les collections "pending_*" : invisibles au public
     * (propriété "approved" = false) jusqu'à la validation des modifications par l'admin.
     *
     * @param  array<string, UploadedFile>  $imageUploads
     * @param  array<string, UploadedFile>  $videoUploads
     * @param  array<string, UploadedFile>  $videoPosters
     * @return list<int> ids des médias ajoutés
     */
    public function stagePending(Property $property, array $imageUploads, array $videoUploads, array $videoPosters = []): array
    {
        $ids = [];

        foreach ($imageUploads as $file) {
            $ids[] = $this->storeImage($property, $file, 'pending_images', ['approved' => false])->id;
        }

        foreach ($videoUploads as $key => $file) {
            $ids[] = $this->storeVideo($property, $file, $videoPosters[$key] ?? null, 'pending_videos', ['approved' => false])->id;
        }

        return $ids;
    }

    /**
     * Validation des modifications : les médias ajoutés deviennent publics, les médias retirés sont supprimés.
     *
     * @param  array{added_media?: list<int>, removed_media?: list<int>}  $changes
     */
    public function applyPending(Property $property, array $changes): void
    {
        $owned = $this->ownedMedia($property, withPending: true)->keyBy('id');

        foreach ((array) ($changes['removed_media'] ?? []) as $id) {
            $owned->get((int) $id)?->delete();
        }

        foreach ((array) ($changes['added_media'] ?? []) as $id) {
            $media = $owned->get((int) $id);

            if ($media && str_starts_with($media->collection_name, 'pending_')) {
                $media->collection_name = $media->collection_name === 'pending_videos' ? 'videos' : 'images';
                $media->setCustomProperty('approved', true);
                $media->save();
            }
        }

        // La couverture a pu être retirée : la première photo restante prend sa place
        if ($property->getMedia('cover')->isEmpty() && ($first = $property->refresh()->getFirstMedia('images'))) {
            $first->collection_name = 'cover';
            $first->save();
        }
    }

    /** Modifications refusées : les médias proposés sont supprimés. */
    public function discardPending(Property $property, array $changes): void
    {
        $this->ownedMedia($property, withPending: true)
            ->whereIn('id', array_map('intval', (array) ($changes['added_media'] ?? [])))
            ->filter(fn (Media $media) => str_starts_with($media->collection_name, 'pending_'))
            ->each->delete();
    }

    private function displayName(UploadedFile $file): string
    {
        return Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 120, '');
    }
}
