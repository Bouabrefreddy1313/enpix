<?php

namespace App\Services;

use App\Enums\PropertyStatus;
use App\Models\Property;
use App\Models\User;
use App\Support\ContactScrubber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Enregistrement d'une annonce par son vendeur.
 *
 *  - Brouillon / à corriger / refusée : les champs et médias sont enregistrés directement (non publics).
 *  - Annonce EN LIGNE : la version publique reste affichée ; champs modifiés et médias ajoutés / retirés
 *    sont stockés dans pending_changes jusqu'à la décision de l'admin (comparaison avant / après).
 *
 * Les coordonnées (téléphone, e-mail, WhatsApp, liens) saisies dans le titre ou la description sont
 * masquées automatiquement et signalées à l'admin (colonne flags).
 */
class SellerPropertyService
{
    /** Champs comparés pour les modifications d'une annonce en ligne. */
    private const TRACKED = [
        'title', 'type', 'rooms', 'price', 'nightly_price', 'deposit_months', 'advance_months', 'agency_fee_type', 'agency_fee',
        'available_from', 'city', 'commune', 'quartier', 'address', 'latitude', 'longitude', 'bedrooms', 'bathrooms', 'living_rooms',
        'surface_m2', 'furnished', 'internal_toilets', 'kitchen', 'electricity_meter', 'water_meter', 'security', 'parking', 'floor',
        'car_access', 'features', 'description', 'road_distance', 'rainy_access', 'transports', 'nearby', 'nearby_note',
    ];

    public function __construct(
        private PropertyMediaService $media,
        private PropertyModerationService $moderation,
    ) {}

    /**
     * @param  array<string, mixed>  $fields  données validées (PropertyForm::sellerPayload)
     * @param  array{imageOrder: list<string>, coverKey: ?string, images: array<string, UploadedFile>, videoOrder: list<string>, videos: array<string, UploadedFile>, posters: array<string, UploadedFile>, removed: list<int>}  $media
     * @return array{property: Property, contacts: list<string>, pending: bool, changed: bool}
     */
    public function save(User $seller, ?Property $property, array $fields, array $media, bool $submit = false): array
    {
        // Jamais d'avantages EnPix sur une annonce vendeur, même si la requête est forcée
        unset($fields['offre_frais_reduits'], $fields['offre_visite_reduite'], $fields['offre_economie']);

        [$fields, $contacts] = $this->scrub($fields);

        $property ??= new Property;

        if ($property->exists && in_array($property->status, [PropertyStatus::Publie, PropertyStatus::Reserve], true)) {
            $changed = $this->stageChanges($property, $seller, $fields, $media, $contacts);

            return ['property' => $property, 'contacts' => $contacts, 'pending' => true, 'changed' => $changed];
        }

        $isNew = ! $property->exists;

        DB::transaction(function () use ($property, $seller, $fields, $contacts, $isNew) {
            $property->fill($fields);

            if ($isNew) {
                $property->forceFill(['user_id' => $seller->id, 'status' => PropertyStatus::Brouillon]);
            }

            $property->flags = $this->mergeFlags($property->flags, $contacts);
            $property->save();

            if ($isNew) {
                $this->moderation->log($property, null, PropertyStatus::Brouillon, $seller, 'Annonce créée.');
            }
        });

        $this->media->sync(
            $property,
            $media['imageOrder'],
            $media['coverKey'],
            $media['images'],
            $media['videoOrder'],
            $media['videos'],
            $media['removed'],
            $media['posters'],
            $media['captions'] ?? [],
        );

        if ($submit) {
            $this->moderation->submit($property->refresh(), $seller);
        }

        return ['property' => $property, 'contacts' => $contacts, 'pending' => false, 'changed' => true];
    }

    /**
     * Annonce en ligne : enregistre les modifications proposées (sans toucher à la version publique).
     *
     * @return bool des modifications ont-elles été proposées ?
     */
    private function stageChanges(Property $property, User $seller, array $fields, array $media, array $contacts): bool
    {
        $diff = [];

        foreach (self::TRACKED as $field) {
            if (! array_key_exists($field, $fields)) {
                continue;
            }

            $current = $property->getAttributeValue($field);
            $current = $current instanceof \BackedEnum ? $current->value : $current;

            if ($this->normalize($current) !== $this->normalize($fields[$field])) {
                $diff[$field] = $fields[$field];
            }
        }

        $removed = array_values(array_unique(array_map('intval', $media['removed'])));

        if ($diff === [] && $media['images'] === [] && $media['videos'] === [] && $removed === []) {
            return false;
        }

        $key = 'property-submit:'.$seller->id;

        if (RateLimiter::tooManyAttempts($key, PropertyModerationService::MAX_SUBMISSIONS_PER_DAY)) {
            throw ValidationException::withMessages([
                'submit' => 'Vous avez atteint la limite de '.PropertyModerationService::MAX_SUBMISSIONS_PER_DAY.' soumissions par jour. Réessayez demain.',
            ]);
        }

        $added = $this->media->stagePending($property, $media['images'], $media['videos'], $media['posters']);
        $previous = $property->pending_changes ?? [];

        $property->forceFill([
            'pending_changes' => [
                'fields' => array_merge($previous['fields'] ?? [], $diff),
                'added_media' => array_values(array_unique(array_merge($previous['added_media'] ?? [], $added))),
                'removed_media' => array_values(array_unique(array_merge($previous['removed_media'] ?? [], $removed))),
                'submitted_at' => now()->toIso8601String(),
            ],
            'flags' => $this->mergeFlags($property->flags, $contacts),
        ])->save();

        RateLimiter::hit($key, 86400);
        $this->moderation->changesSubmitted($property, $seller);

        return true;
    }

    /**
     * Masque les coordonnées du titre et de la description.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function scrub(array $fields): array
    {
        $contacts = [];

        foreach (['title', 'description', 'quartier', 'address'] as $field) {
            if (! isset($fields[$field]) || ! is_string($fields[$field])) {
                continue;
            }

            foreach (ContactScrubber::detect($fields[$field]) as $match) {
                $contacts[] = $match['value'];
            }

            $fields[$field] = ContactScrubber::scrub($fields[$field]);
        }

        return [$fields, array_values(array_unique($contacts))];
    }

    private function mergeFlags(?array $flags, array $contacts): ?array
    {
        if ($contacts === []) {
            return $flags;
        }

        $flags ??= [];
        $flags['contacts'] = array_values(array_unique(array_merge($flags['contacts'] ?? [], $contacts)));

        return $flags;
    }

    private function normalize(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_values($value),
            is_numeric($value) => (float) $value,
            is_bool($value) => $value,
            $value === null, $value === '' => null,
            default => trim((string) $value),
        };
    }
}
