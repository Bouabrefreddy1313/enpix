<?php

namespace App\Livewire\Seller\Properties;

use App\Livewire\Admin\Properties\Editor as AdminEditor;
use App\Models\Property;
use App\Services\SellerPropertyService;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Throwable;

/**
 * Dépôt / modification d'une annonce par un vendeur : même formulaire en 5 étapes que l'admin,
 * avec ses propres limites (20 photos, 2 vidéos de 50 Mo) et le cycle de validation :
 *   - « Enregistrer en brouillon » ou « Soumettre pour validation » ;
 *   - annonce en ligne : « Envoyer les modifications » (validées par l'admin avant publication).
 * Le vendeur ne choisit jamais le statut, la mise en avant ni le propriétaire (PropertyForm::sellerPayload).
 */
#[Layout('layouts::seller')]
class Editor extends AdminEditor
{
    public const SELLER_MAX_IMAGES = 20;

    public const SELLER_MAX_VIDEOS = 2;

    /** 50 Mo par vidéo. */
    public const SELLER_VIDEO_MAX_KB = 51200;

    public function maxImages(): int
    {
        return self::SELLER_MAX_IMAGES;
    }

    public function maxVideos(): int
    {
        return self::SELLER_MAX_VIDEOS;
    }

    public function videoMaxKb(): int
    {
        return min(self::SELLER_VIDEO_MAX_KB, (int) config('immo.media.video_max_kb'));
    }

    /** Les avantages EnPix n'existent pas pour un vendeur : toute tentative de les modifier est refusée. */
    public function updating(string $name, mixed $value): void
    {
        abort_if(str_starts_with($name, 'offre'), 403);
    }

    public function mount(?Property $property = null): void
    {
        parent::mount($property);

        // Pas de conditions pré-remplies pour un vendeur ; options EnPix toujours désactivées
        if (! $this->property) {
            $this->form->deposit_months = null;
            $this->form->advance_months = null;
        }
        $this->offreFraisReduits = false;
        $this->offreVisiteReduite = false;
    }

    public function isSellerMode(): bool
    {
        return true;
    }

    public function backUrl(): string
    {
        return route('seller.properties.index');
    }

    /** @param  'draft'|'submit'|'keep'  $intent */
    public function save(string $intent = 'keep'): void
    {
        $this->property
            ? $this->authorize('update', $this->property)
            : $this->authorize('create', Property::class);

        $this->form->normalize();

        try {
            $this->validate($this->form->rulesFor([1, 2, 3, 5]), [], $this->form->attributeNames());
            $this->validateMediaLimits();

            if ($intent === 'submit' && count($this->imageOrder) === 0) {
                throw ValidationException::withMessages(['media' => 'Ajoutez au moins une photo avant de soumettre votre annonce.']);
            }
        } catch (ValidationException $e) {
            $this->step = $this->form->stepOf(array_key_first($e->errors()));
            $this->toast('Certains champs sont à corriger.', 'error');

            throw $e;
        }

        try {
            $result = app(SellerPropertyService::class)->save(
                auth()->user(),
                $this->property,
                $this->form->sellerPayload(),
                [
                    'imageOrder' => $this->imageOrder,
                    'coverKey' => $this->coverKey,
                    'images' => $this->pendingImages,
                    'videoOrder' => $this->videoOrder,
                    'videos' => $this->pendingVideos,
                    'posters' => $this->pendingPosters,
                    'removed' => $this->removedMediaIds,
                    'captions' => $this->captions,
                ],
                submit: $intent === 'submit',
            );
        } catch (ValidationException $e) {
            // Limite de soumissions atteinte, photo manquante…
            $this->toast(collect($e->errors())->flatten()->first(), 'error');

            return;
        } catch (Throwable $e) {
            Log::error('Échec de l\'enregistrement d\'une annonce vendeur', ['property' => $this->property?->id, 'exception' => $e]);
            $this->toast('L\'enregistrement a échoué. Réessayez dans un instant.', 'error');

            return;
        }

        $message = match (true) {
            $result['pending'] && ! $result['changed'] => 'Aucune modification à envoyer.',
            $result['pending'] => 'Modifications envoyées pour validation. La version actuelle reste en ligne en attendant.',
            $intent === 'submit' => 'Annonce envoyée pour validation. Nous vous prévenons dès qu\'elle est en ligne.',
            default => 'Brouillon enregistré.',
        };

        if ($result['contacts'] !== []) {
            $message .= ' Les coordonnées ne sont pas autorisées : elles ont été masquées.';
        }

        session()->flash('toast', ['message' => $message, 'type' => $result['contacts'] !== [] ? 'warning' : 'success']);
        $this->redirectRoute('seller.properties.index', navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.properties.editor')
            ->title($this->property ? 'Modifier '.$this->property->reference : 'Publier mon logement à louer');
    }
}
