<?php

namespace App\Livewire\Admin\Properties;

use App\Enums\PropertyStatus;
use App\Livewire\Forms\PropertyForm;
use App\Models\Property;
use App\Services\PropertyMediaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Création ET modification d'une annonce, en 5 étapes.
 */
#[Layout('layouts::admin')]
class Editor extends Component
{
    use WithFileUploads;

    public const STEPS = [
        1 => 'Infos générales',
        2 => 'Localisation',
        3 => 'Caractéristiques',
        4 => 'Médias',
        5 => 'Publication',
    ];

    public ?Property $property = null;

    public PropertyForm $form;

    public int $step = 1;

    /** Étape la plus avancée atteinte (navigation libre jusque-là). */
    public int $maxStep = 1;

    /** Fichier en cours d'envoi (un à la fois, pour une progression par fichier). */
    public ?TemporaryUploadedFile $upload = null;

    /** @var array<string, TemporaryUploadedFile> */
    public array $pendingImages = [];

    /** @var array<string, TemporaryUploadedFile> */
    public array $pendingVideos = [];

    /** Miniature d'une vidéo, capturée par le navigateur et envoyée juste après elle. */
    public ?TemporaryUploadedFile $posterUpload = null;

    /** @var array<string, TemporaryUploadedFile> miniatures des vidéos en attente (même clé que la vidéo) */
    public array $pendingPosters = [];

    /** Clé de la dernière vidéo reçue : la miniature qui suit lui est rattachée. */
    #[Locked]
    public ?string $lastVideoKey = null;

    /** @var list<string> clés "media:{id}" ou "upload:{clé}" dans l'ordre d'affichage */
    public array $imageOrder = [];

    /** @var list<string> */
    public array $videoOrder = [];

    public ?string $coverKey = null;

    /** @var list<int> médias existants à supprimer à l'enregistrement */
    public array $removedMediaIds = [];

    /** Avantages EnPix (admin uniquement : PropertyPolicy::manageOffers). Jamais dans le formulaire vendeur. */
    public bool $offreFraisReduits = false;

    public bool $offreVisiteReduite = false;

    /** @var array<string, ?string> légende de chaque photo (clé de galerie => salon, chambre…) */
    public array $captions = [];

    /** @var array<string, ?string> texte alternatif personnalisé de chaque photo (admin) */
    public array $alts = [];

    public function mount(?Property $property = null): void
    {
        $this->property = $property?->exists ? $property : null;

        if ($this->property) {
            $this->authorize('update', $this->property);

            $this->form->setProperty($this->property);
            $this->offreFraisReduits = (bool) $this->property->offre_frais_reduits;
            $this->offreVisiteReduite = (bool) $this->property->offre_visite_reduite;
            $this->maxStep = count(self::STEPS);

            $media = $this->property->media()->orderBy('order_column')->get();
            $cover = $media->firstWhere('collection_name', 'cover');

            $this->imageOrder = $media->whereIn('collection_name', ['cover', 'images'])
                ->sortBy(fn (Media $m) => $m->collection_name === 'cover' ? 0 : 1)
                ->map(fn (Media $m) => 'media:'.$m->id)->values()->all();

            $this->coverKey = $cover ? 'media:'.$cover->id : ($this->imageOrder[0] ?? null);

            foreach ($media->whereIn('collection_name', ['cover', 'images']) as $m) {
                $this->captions['media:'.$m->id] = $m->getCustomProperty('caption');
                $this->alts['media:'.$m->id] = $m->getCustomProperty('alt');
            }

            $this->videoOrder = $media->where('collection_name', 'videos')
                ->map(fn (Media $m) => 'media:'.$m->id)->values()->all();
        } else {
            $this->authorize('create', Property::class);

            // Conditions habituelles pré-remplies (Admin → Paramètres → Offre EnPix)
            $this->form->deposit_months = \App\Support\Offre::cautionDefaut();
            $this->form->advance_months = \App\Support\Offre::avanceDefaut();
        }
    }

    /* =========================================================
     |  Navigation entre étapes
     | ========================================================= */

    public function next(): void
    {
        $this->validateStep($this->step);

        $this->step = min($this->step + 1, count(self::STEPS));
        $this->maxStep = max($this->maxStep, $this->step);
    }

    public function previous(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    public function goToStep(int $step): void
    {
        if ($step >= 1 && $step <= $this->maxStep) {
            $this->step = $step;
        }
    }

    protected function validateStep(int $step): void
    {
        $this->form->normalize();

        if ($step === 4) {
            $this->validateMediaLimits();

            return;
        }

        $this->validate($this->form->rulesFor([$step]), [], $this->form->attributeNames());
    }

    /* =========================================================
     |  Médias
     | ========================================================= */

    /** Appelé après chaque envoi de fichier (Alpine envoie les fichiers un par un). */
    public function updatedUpload(): void
    {
        $file = $this->upload;
        $this->upload = null;

        if (! $file instanceof TemporaryUploadedFile) {
            return;
        }

        $isVideo = str_starts_with((string) $file->getMimeType(), 'video/');
        $name = $file->getClientOriginalName();

        $validator = Validator::make(['file' => $file], [
            // Type réel détecté dans le contenu (mimetypes) + extension cohérente (fichiers "photo.php.jpg" refusés)
            'file' => $isVideo
                ? ['bail', 'file', 'max:'.$this->videoMaxKb(), 'extensions:mp4,mov', 'mimetypes:'.implode(',', config('immo.media.video_mimes')), new \App\Rules\RealFileType(\App\Rules\RealFileType::VIDEOS)]
                : ['bail', 'file', 'max:'.config('immo.media.image_max_kb'), 'extensions:jpg,jpeg,png,webp', 'mimetypes:'.implode(',', config('immo.media.image_mimes')), \App\Rules\RealFileType::images()],
        ], [
            'file.extensions' => $isVideo ? 'Extension non acceptée (MP4 ou MOV).' : 'Extension non acceptée (JPG, PNG ou WebP).',
            'file.mimetypes' => $isVideo ? 'Format vidéo non accepté (MP4 ou MOV).' : 'Format non accepté (JPG, PNG ou WebP).',
            'file.max' => $isVideo ? 'Vidéo trop lourde ('.(int) ($this->videoMaxKb() / 1024).' Mo maximum).' : 'Image trop lourde (10 Mo maximum).',
        ]);

        if ($validator->fails()) {
            $this->toast("{$name} : ".$validator->errors()->first('file'), 'error');

            return;
        }

        $key = Str::lower(Str::random(12));

        if ($isVideo) {
            if (count($this->videoOrder) >= $this->maxVideos()) {
                $this->toast('Maximum '.$this->maxVideos().' vidéos par annonce.', 'error');

                return;
            }

            $this->pendingVideos[$key] = $file;
            $this->videoOrder[] = 'upload:'.$key;
            $this->lastVideoKey = $key;
        } else {
            if (count($this->imageOrder) >= $this->maxImages()) {
                $this->toast('Maximum '.$this->maxImages().' photos par annonce.', 'error');

                return;
            }

            $this->pendingImages[$key] = $file;
            $this->imageOrder[] = 'upload:'.$key;
            $this->coverKey ??= 'upload:'.$key;
        }

        $this->resetErrorBag('media');
    }

    public function removeImage(string $key): void
    {
        $this->forgetMediaKey($key, $this->imageOrder, $this->pendingImages);

        if ($this->coverKey === $key) {
            $this->coverKey = $this->imageOrder[0] ?? null;
        }
    }

    /**
     * Miniature capturée par le navigateur pour la vidéo qui vient d'être envoyée.
     * Image uniquement (type réel vérifié), 5 Mo max ; en cas de problème, la vidéo reste sans miniature.
     */
    public function updatedPosterUpload(): void
    {
        $file = $this->posterUpload;
        $this->posterUpload = null;

        if (! $file instanceof TemporaryUploadedFile || $this->lastVideoKey === null || ! isset($this->pendingVideos[$this->lastVideoKey])) {
            return;
        }

        $valid = Validator::make(['file' => $file], [
            'file' => ['bail', 'file', 'max:5120', 'extensions:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', \App\Rules\RealFileType::images()],
        ])->passes();

        if ($valid) {
            $this->pendingPosters[$this->lastVideoKey] = $file;
        }

        $this->lastVideoKey = null;
    }

    public function removeVideo(string $key): void
    {
        $this->forgetMediaKey($key, $this->videoOrder, $this->pendingVideos);

        if (str_starts_with($key, 'upload:')) {
            unset($this->pendingPosters[substr($key, 7)]);
        }
    }

    public function setCover(string $key): void
    {
        if (in_array($key, $this->imageOrder, true)) {
            $this->coverKey = $key;
        }
    }

    /** wire:sort → ($item, $position) */
    public function sortImages(string $key, int $position): void
    {
        $this->imageOrder = $this->moveKey($this->imageOrder, $key, $position);
    }

    public function sortVideos(string $key, int $position): void
    {
        $this->videoOrder = $this->moveKey($this->videoOrder, $key, $position);
    }

    protected function forgetMediaKey(string $key, array &$order, array &$pending): void
    {
        if (! in_array($key, $order, true)) {
            return;
        }

        $order = array_values(array_diff($order, [$key]));
        [$kind, $id] = explode(':', $key, 2);

        if ($kind === 'upload') {
            unset($pending[$id]);
        } else {
            $this->removedMediaIds[] = (int) $id;
        }
    }

    protected function moveKey(array $order, string $key, int $position): array
    {
        if (! in_array($key, $order, true)) {
            return $order;
        }

        $order = array_values(array_diff($order, [$key]));
        array_splice($order, max(0, min($position, count($order))), 0, [$key]);

        return $order;
    }

    protected function validateMediaLimits(): void
    {
        if (count($this->imageOrder) > $this->maxImages()) {
            throw ValidationException::withMessages(['media' => 'Maximum '.$this->maxImages().' photos par annonce.']);
        }

        if (count($this->videoOrder) > $this->maxVideos()) {
            throw ValidationException::withMessages(['media' => 'Maximum '.$this->maxVideos().' vidéos par annonce.']);
        }
    }

    /** Médias déjà enregistrés de l'annonce, indexés par id (une seule requête par rendu). */
    #[Computed]
    public function savedMedia()
    {
        return $this->property
            ? $this->property->media()->get()->keyBy('id')
            : collect();
    }

    /** @return list<array{key: string, url: ?string, name: string, pending: bool}> */
    #[Computed]
    public function galleryImages(): array
    {
        return collect($this->imageOrder)->map(function (string $key) {
            [$kind, $id] = explode(':', $key, 2);

            if ($kind === 'upload') {
                $file = $this->pendingImages[$id] ?? null;

                return $file ? ['key' => $key, 'url' => $file->temporaryUrl(), 'name' => $file->getClientOriginalName(), 'pending' => true] : null;
            }

            $media = $this->savedMedia->get((int) $id);

            return $media ? ['key' => $key, 'url' => \App\Support\MediaUrl::available($media, ['thumb']), 'name' => $media->name, 'pending' => false] : null;
        })->filter()->values()->all();
    }

    /** @return list<array{key: string, url: ?string, poster: ?string, name: string, size: string, pending: bool}> */
    #[Computed]
    public function galleryVideos(): array
    {
        return collect($this->videoOrder)->map(function (string $key) {
            [$kind, $id] = explode(':', $key, 2);

            if ($kind === 'upload') {
                $file = $this->pendingVideos[$id] ?? null;

                return $file ? [
                    'key' => $key, 'url' => $file->temporaryUrl(), 'poster' => isset($this->pendingPosters[$id]) ? $this->pendingPosters[$id]->temporaryUrl() : null,
                    'name' => $file->getClientOriginalName(), 'size' => $this->humanSize($file->getSize()), 'pending' => true,
                ] : null;
            }

            $media = $this->savedMedia->get((int) $id);

            return $media ? [
                'key' => $key, 'url' => \App\Support\MediaUrl::video($media),
                'poster' => $media->hasGeneratedConversion('poster') ? \App\Support\MediaUrl::conversion($media, 'poster') : null,
                'name' => $media->name, 'size' => $media->human_readable_size, 'pending' => false,
            ] : null;
        })->filter()->values()->all();
    }

    /** Check-list SEO (score) — affichée à l'admin et au vendeur. */
    #[Computed]
    public function seoChecklist(): array
    {
        $photos = count($this->imageOrder);

        return \App\Services\Seo\ListingChecklist::evaluate([
            'title' => $this->form->title,
            'description' => $this->form->description,
            'quartier' => $this->form->quartier,
            'photos' => $photos,
            'captioned' => collect($this->imageOrder)->filter(fn ($key) => filled($this->captions[$key] ?? null))->count(),
            'rent' => filled($this->form->price) || filled($this->form->nightly_price),
            'entry' => $this->form->isShortStay() || $this->form->entryCostPreview() !== null || $this->offreFraisReduits,
        ]);
    }

    /** Aperçu Google (titre et description tels qu'ils apparaîtront). */
    #[Computed]
    public function snippet(): array
    {
        $property = $this->property?->replicate() ?? new Property;
        $form = $this->form;
        $int = fn ($v) => filled($v) ? (int) preg_replace('/\D/', '', (string) $v) : null;

        $property->forceFill([
            'title' => $form->title, 'type' => \App\Enums\PropertyType::tryFrom($form->type) ?? \App\Enums\PropertyType::Appartement,
            'rooms' => $int($form->rooms), 'commune' => $form->commune, 'quartier' => $form->quartier, 'city' => $form->city,
            'price' => $int($form->price), 'nightly_price' => $int($form->nightly_price),
            'deposit_months' => $int($form->deposit_months), 'advance_months' => $int($form->advance_months),
            'agency_fee_type' => $form->agency_fee_type ?: null, 'agency_fee' => $int($form->agency_fee),
            'lease_duration' => $form->isShortStay() ? 'courte_duree' : 'longue_duree',
            'furnished' => $form->furnished, 'parking' => $form->parking, 'security' => $form->security,
            'electricity_meter' => $form->electricity_meter ?: null, 'internal_toilets' => $form->internal_toilets,
            'surface_m2' => $int($form->surface_m2), 'available_from' => $form->available_from ?: null,
            'seo_title' => $form->seo_title ?: null, 'seo_description' => $form->seo_description ?: null,
            'description' => $form->description,
        ]);
        $property->offre_frais_reduits = ! $this->isSellerMode() && $this->offreFraisReduits;
        $property->entry_cost = $property->computeEntryCost();
        $property->slug = $property->seoSlug();
        $property->reference ??= 'IMM-XXXX';

        $seo = app(\App\Services\Seo\SeoService::class);

        return [
            'title' => $seo->propertyTitle($property),
            'description' => $seo->propertyDescription($property),
            'url' => preg_replace('#^https?://#', '', url('/annonce/'.$property->slug.'-'.\Illuminate\Support\Str::lower($property->reference))),
        ];
    }

    private function humanSize(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' Mo' : max(1, round($bytes / 1024)).' Ko';
    }

    /* =========================================================
     |  Enregistrement
     | ========================================================= */

    /** @param  'draft'|'publish'|'keep'  $intent */
    public function save(string $intent = 'keep'): void
    {
        $mediaService = app(PropertyMediaService::class);

        $this->property
            ? $this->authorize('update', $this->property)
            : $this->authorize('create', Property::class);

        $this->form->normalize();

        try {
            $this->validate($this->form->rulesFor([1, 2, 3, 5]), [], $this->form->attributeNames());
            $this->validateMediaLimits();

            if ($intent === 'publish' && count($this->imageOrder) === 0) {
                throw ValidationException::withMessages(['media' => 'Ajoutez au moins une photo avant de publier l\'annonce.']);
            }
        } catch (ValidationException $e) {
            $this->step = $this->form->stepOf(array_key_first($e->errors()));
            $this->toast('Certains champs sont à corriger.', 'error');

            throw $e;
        }

        $property = $this->property ?? new Property;
        $isNew = ! $property->exists;
        $from = $isNew ? null : $property->status;

        $property->status = match ($intent) {
            'draft' => PropertyStatus::Brouillon,
            'publish' => PropertyStatus::Publie,
            default => $property->status ?? PropertyStatus::Brouillon,
        };

        DB::transaction(function () use ($property, $isNew, $from) {
            // Annonce de l'agence : l'admin en est le propriétaire, publiée sans validation
            if ($isNew) {
                $property->user_id = auth()->id();
            }

            $property->fill($this->form->payload());

            // Avantages EnPix : uniquement si l'utilisateur en a le droit (admin) ; sinon jamais modifiés
            if (auth()->user()->can('manageOffers', Property::class)) {
                $property->forceFill([
                    'offre_frais_reduits' => $this->offreFraisReduits,
                    'offre_visite_reduite' => $this->offreVisiteReduite,
                ]);
            }

            $property->save();

            if ($isNew || $from !== $property->status) {
                app(\App\Services\PropertyModerationService::class)->log($property, $from, $property->status, auth()->user(),
                    $isNew ? 'Annonce créée par l\'agence.' : 'Statut modifié par l\'agence.');
            }
        });

        try {
            $mediaService->sync(
                $property,
                $this->imageOrder,
                $this->coverKey,
                $this->pendingImages,
                $this->videoOrder,
                $this->pendingVideos,
                $this->removedMediaIds,
                $this->pendingPosters,
                $this->captions,
                $this->alts,
            );
        } catch (Throwable $e) {
            Log::error('Échec de l\'enregistrement des médias', ['property' => $property->id, 'exception' => $e]);

            // L'annonce est enregistrée : on bascule en mode édition pour réessayer les médias.
            session()->flash('toast', ['message' => 'Annonce enregistrée, mais certains médias n\'ont pas pu être traités. Réessayez.', 'type' => 'warning']);
            $this->redirectRoute('admin.properties.edit', $property, navigate: true);

            return;
        }

        $message = match (true) {
            $property->status === PropertyStatus::Publie && $intent === 'publish' => "Annonce {$property->reference} publiée.",
            $isNew => "Annonce {$property->reference} enregistrée en brouillon.",
            default => "Annonce {$property->reference} mise à jour.",
        };

        session()->flash('toast', ['message' => $message, 'type' => 'success']);
        $this->redirectRoute('admin.properties.index', navigate: true);
    }

    /* =========================================================
     |  Paramètres (surchargés par l'éditeur du vendeur)
     | ========================================================= */

    public function maxImages(): int
    {
        return PropertyMediaService::MAX_IMAGES;
    }

    public function maxVideos(): int
    {
        return PropertyMediaService::MAX_VIDEOS;
    }

    /** Taille maximale d'une vidéo (Ko). */
    public function videoMaxKb(): int
    {
        return (int) config('immo.media.video_max_kb');
    }

    /** Éditeur du vendeur : pas de mise en avant, soumission à la validation, aperçu. */
    public function isSellerMode(): bool
    {
        return false;
    }

    public function backUrl(): string
    {
        return route('admin.properties.index');
    }

    protected function toast(string $message, string $type = 'success'): void
    {
        $this->dispatch('toast', message: $message, type: $type);
    }

    public function render()
    {
        return view('livewire.admin.properties.editor')
            ->title($this->property ? 'Modifier '.$this->property->reference : 'Nouvelle annonce');
    }
}
