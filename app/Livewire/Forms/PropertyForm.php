<?php

namespace App\Livewire\Forms;

use App\Enums\AgencyFeeType;
use App\Enums\ElectricityMeter;
use App\Enums\Kitchen;
use App\Enums\PropertyFeature;
use App\Enums\PropertyType;
use App\Enums\SecurityFeature;
use App\Enums\WaterMeter;
use App\Models\Property;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Champs d'une annonce de LOCATION + règles de validation regroupées par étape du formulaire.
 * (Avec Livewire, ce Form object joue le rôle d'un Form Request.) Utilisé par l'admin et par le vendeur
 * (le vendeur n'envoie que sellerPayload() : jamais la mise en avant, le statut ou les champs SEO).
 */
class PropertyForm extends Form
{
    // Étape 1 — Le logement et le loyer
    public string $title = '';

    public string $type = '';

    /** Nombre de pièces (studio = 1, chambre salon = 2). */
    public int|string|null $rooms = null;

    /** Loyer mensuel (FCFA). */
    public int|string|null $price = null;

    /** Prix par nuit (résidence meublée, courte durée). */
    public int|string|null $nightly_price = null;

    public int|string|null $deposit_months = null;

    public int|string|null $advance_months = null;

    public ?string $agency_fee_type = 'mois';

    public int|string|null $agency_fee = null;

    /** Date de disponibilité (vide = immédiatement). */
    public ?string $available_from = null;

    // Étape 2 — Localisation
    public string $city = 'Abidjan';

    public string $commune = '';

    public string $quartier = '';

    public ?string $address = null;

    public int|float|string|null $latitude = null;

    public int|float|string|null $longitude = null;

    // Étape 3 — Caractéristiques
    public int|string|null $bedrooms = 0;

    public int|string|null $bathrooms = 0;

    public int|string|null $living_rooms = 0;

    public int|string|null $surface_m2 = null;

    public bool $furnished = false;

    /** '1' | '0' | '' (liste déroulante Oui / Non / non précisé) */
    public ?string $internal_toilets = null;

    public ?string $kitchen = null;

    public ?string $electricity_meter = null;

    public ?string $water_meter = null;

    /** @var list<string> gardien, clôture, portail */
    public array $security = [];

    public bool $parking = false;

    public int|string|null $floor = null;

    /** '1' | '0' | '' */
    public ?string $car_access = null;

    /** @var list<string> */
    public array $features = [];

    /** Infos du quartier (config/location.php). */
    public ?string $road_distance = null;

    public ?string $rainy_access = null;

    /** @var list<string> */
    public array $transports = [];

    /** @var list<string> */
    public array $nearby = [];

    public ?string $nearby_note = null;

    // Étape 5 — Description & publication
    public string $description = '';

    public bool $is_featured = false;

    /** SEO (admin) : laissés vides, ils sont générés automatiquement. */
    public ?string $seo_title = null;

    public ?string $seo_description = null;

    public function setProperty(Property $property): void
    {
        $this->fill([
            'title' => $property->title,
            'type' => $property->type->value,
            'rooms' => $property->rooms,
            'price' => $property->price,
            'nightly_price' => $property->nightly_price,
            'deposit_months' => $property->deposit_months,
            'advance_months' => $property->advance_months,
            'agency_fee_type' => $property->agency_fee_type?->value ?? 'mois',
            'agency_fee' => $property->agency_fee,
            'available_from' => $property->available_from?->toDateString(),
            'city' => $property->city,
            'commune' => $property->commune,
            'quartier' => $property->quartier,
            'address' => $property->address,
            'latitude' => $property->latitude,
            'longitude' => $property->longitude,
            'bedrooms' => $property->bedrooms,
            'bathrooms' => $property->bathrooms,
            'living_rooms' => $property->living_rooms,
            'surface_m2' => $property->surface_m2,
            'furnished' => $property->furnished,
            'internal_toilets' => $property->internal_toilets === null ? null : ($property->internal_toilets ? '1' : '0'),
            'kitchen' => $property->kitchen?->value,
            'electricity_meter' => $property->electricity_meter?->value,
            'water_meter' => $property->water_meter?->value,
            'security' => $property->security ?? [],
            'parking' => $property->parking,
            'floor' => $property->floor,
            'car_access' => $property->car_access === null ? null : ($property->car_access ? '1' : '0'),
            'features' => $property->features ?? [],
            'road_distance' => $property->road_distance,
            'rainy_access' => $property->rainy_access,
            'transports' => $property->transports ?? [],
            'nearby' => $property->nearby ?? [],
            'nearby_note' => $property->nearby_note,
            'description' => $property->description,
            'is_featured' => $property->is_featured,
            'seo_title' => $property->seo_title,
            'seo_description' => $property->seo_description,
        ]);
    }

    public function isShortStay(): bool
    {
        return $this->type === PropertyType::ResidenceMeublee->value;
    }

    /** Nettoie les saisies avant validation ("150 000" → 150000, champs vides → null…). */
    public function normalize(): void
    {
        $int = fn ($v) => filled($v) ? (int) preg_replace('/\D/', '', (string) $v) : null;

        $this->title = trim($this->title);
        $this->quartier = trim($this->quartier);
        $this->address = filled($this->address) ? trim($this->address) : null;
        $this->price = $int($this->price);
        $this->nightly_price = $int($this->nightly_price);
        $this->agency_fee = $int($this->agency_fee);

        foreach (['rooms', 'deposit_months', 'advance_months', 'surface_m2', 'floor'] as $field) {
            $this->{$field} = filled($this->{$field}) ? (int) $this->{$field} : null;
        }

        foreach (['latitude', 'longitude'] as $coord) {
            $this->{$coord} = filled($this->{$coord}) ? str_replace(',', '.', (string) $this->{$coord}) : null;
        }

        foreach (['bedrooms', 'bathrooms', 'living_rooms'] as $field) {
            $this->{$field} = filled($this->{$field}) ? (int) $this->{$field} : 0;
        }

        $this->transports = array_values(array_intersect($this->transports, array_keys(config('location.transports'))));
        $this->nearby = array_values(array_intersect($this->nearby, array_keys(config('location.nearby'))));

        foreach (['kitchen', 'electricity_meter', 'water_meter', 'agency_fee_type', 'available_from', 'seo_title', 'seo_description', 'internal_toilets', 'car_access', 'road_distance', 'rainy_access', 'nearby_note'] as $field) {
            $this->{$field} = filled($this->{$field}) ? trim((string) $this->{$field}) : null;
        }

        // Studio = 1 pièce, chambre salon = 2 pièces
        if ($this->type !== '' && ($type = PropertyType::tryFrom($this->type)) && $type->defaultRooms()) {
            $this->rooms = $type->defaultRooms();
        }

        // Courte durée : pas de caution / avance / frais d'agence ni de loyer mensuel obligatoire
        if ($this->isShortStay()) {
            $this->deposit_months = $this->advance_months = $this->agency_fee = null;
            $this->price ??= 0;
        } else {
            $this->nightly_price = null;
        }

        if ($this->agency_fee === null) {
            $this->agency_fee_type = null;
        }

        $this->security = array_values(array_unique(array_intersect($this->security, SecurityFeature::values())));
        $this->features = array_values(array_unique($this->features));
    }

    /**
     * Règles d'une ou plusieurs étapes, préfixées "form." pour le composant.
     *
     * @param  list<int>  $steps
     * @return array<string, mixed>
     */
    public function rulesFor(array $steps): array
    {
        $rules = [];

        foreach ($steps as $step) {
            $rules += match ($step) {
                1 => [
                    'title' => ['required', 'string', 'min:5', 'max:150'],
                    'type' => ['required', Rule::in(PropertyType::values())],
                    'rooms' => [Rule::requiredIf(fn () => in_array($this->type, ['appartement', 'maison_basse', 'villa', 'duplex'], true)), 'nullable', 'integer', 'min:1', 'max:20'],
                    'price' => [Rule::requiredIf(fn () => ! $this->isShortStay()), 'nullable', 'integer', 'min:0', 'max:100000000'],
                    'nightly_price' => [Rule::requiredIf(fn () => $this->isShortStay()), 'nullable', 'integer', 'min:1', 'max:10000000'],
                    'deposit_months' => ['nullable', 'integer', 'min:0', 'max:24'],
                    'advance_months' => ['nullable', 'integer', 'min:0', 'max:24'],
                    'agency_fee_type' => ['nullable', Rule::enum(AgencyFeeType::class)],
                    'agency_fee' => ['nullable', 'integer', 'min:0', $this->agency_fee_type === 'mois' ? 'max:12' : 'max:100000000'],
                    'available_from' => ['nullable', 'date', 'after_or_equal:'.now()->subYear()->toDateString(), 'before:'.now()->addYear()->toDateString()],
                ],
                2 => [
                    'city' => ['required', 'string', 'max:100'],
                    'commune' => ['required', 'string', Rule::in(config('immo.communes'))],
                    'quartier' => ['required', 'string', 'max:150'],
                    'address' => ['nullable', 'string', 'max:255'],
                    'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:form.longitude'],
                    'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:form.latitude'],
                    'road_distance' => ['nullable', Rule::in(array_keys(config('location.road_distances')))],
                    'rainy_access' => ['nullable', Rule::in(array_keys(config('location.rainy_access')))],
                    'transports' => ['array'],
                    'transports.*' => [Rule::in(array_keys(config('location.transports')))],
                    'nearby' => ['array'],
                    'nearby.*' => [Rule::in(array_keys(config('location.nearby')))],
                    'nearby_note' => ['nullable', 'string', 'max:200'],
                ],
                3 => [
                    'bedrooms' => ['required', 'integer', 'min:0', 'max:20'],
                    'bathrooms' => ['required', 'integer', 'min:0', 'max:20'],
                    'living_rooms' => ['required', 'integer', 'min:0', 'max:10'],
                    'surface_m2' => ['nullable', 'integer', 'min:1', 'max:100000'],
                    'furnished' => ['boolean'],
                    'internal_toilets' => ['nullable', 'in:0,1'],
                    'kitchen' => ['nullable', Rule::enum(Kitchen::class)],
                    'electricity_meter' => ['nullable', Rule::enum(ElectricityMeter::class)],
                    'water_meter' => ['nullable', Rule::enum(WaterMeter::class)],
                    'security' => ['array'],
                    'security.*' => [Rule::enum(SecurityFeature::class)],
                    'parking' => ['boolean'],
                    'floor' => ['nullable', 'integer', 'min:0', 'max:60'],
                    'car_access' => ['nullable', 'in:0,1'],
                    'features' => ['array'],
                    'features.*' => [Rule::enum(PropertyFeature::class)],
                ],
                5 => [
                    'description' => ['required', 'string', 'min:30', 'max:10000'],
                    'is_featured' => ['boolean'],
                    'seo_title' => ['nullable', 'string', 'max:70'],
                    'seo_description' => ['nullable', 'string', 'max:170'],
                ],
                default => [],
            };
        }

        return collect($rules)->mapWithKeys(fn ($rule, $field) => ['form.'.$field => $rule])->all();
    }

    /** @return array<string, string> */
    public function attributeNames(): array
    {
        return collect([
            'title' => 'titre',
            'type' => 'type de logement',
            'rooms' => 'nombre de pièces',
            'price' => 'loyer mensuel',
            'nightly_price' => 'prix par nuit',
            'deposit_months' => 'mois de caution',
            'advance_months' => 'mois d\'avance',
            'agency_fee_type' => 'type de frais d\'agence',
            'agency_fee' => 'frais d\'agence',
            'available_from' => 'date de disponibilité',
            'city' => 'ville',
            'commune' => 'commune',
            'quartier' => 'quartier',
            'address' => 'adresse',
            'latitude' => 'latitude',
            'longitude' => 'longitude',
            'bedrooms' => 'chambres',
            'bathrooms' => 'douches',
            'living_rooms' => 'salons',
            'surface_m2' => 'surface',
            'kitchen' => 'cuisine',
            'electricity_meter' => 'compteur d\'électricité',
            'water_meter' => 'compteur d\'eau',
            'security' => 'sécurité',
            'floor' => 'étage',
            'features' => 'équipements',
            'features.*' => 'équipement',
            'description' => 'description',
            'seo_title' => 'titre Google',
            'seo_description' => 'description Google',
        ])->mapWithKeys(fn ($label, $field) => ['form.'.$field => $label])->all();
    }

    /** Étape à laquelle appartient un champ (pour y ramener l'utilisateur en cas d'erreur). */
    public function stepOf(string $errorKey): int
    {
        $field = str($errorKey)->after('form.')->before('.')->toString();

        foreach ([1, 2, 3, 5] as $step) {
            if (array_key_exists('form.'.$field, $this->rulesFor([$step]))) {
                return $step;
            }
        }

        return 4;
    }

    /** Données à enregistrer sur le modèle (admin). */
    public function payload(): array
    {
        return [
            'title' => $this->title,
            'type' => $this->type,
            'rooms' => $this->rooms,
            'price' => (int) $this->price,
            'nightly_price' => $this->nightly_price,
            'deposit_months' => $this->deposit_months,
            'advance_months' => $this->advance_months,
            'agency_fee_type' => $this->agency_fee_type,
            'agency_fee' => $this->agency_fee,
            'available_from' => $this->available_from,
            'city' => $this->city,
            'commune' => $this->commune,
            'quartier' => $this->quartier,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'bedrooms' => (int) $this->bedrooms,
            'bathrooms' => (int) $this->bathrooms,
            'living_rooms' => (int) $this->living_rooms,
            'surface_m2' => $this->surface_m2,
            'furnished' => $this->furnished,
            'internal_toilets' => filled($this->internal_toilets) ? $this->internal_toilets === '1' : null,
            'kitchen' => $this->kitchen,
            'electricity_meter' => $this->electricity_meter,
            'water_meter' => $this->water_meter,
            'security' => $this->security,
            'parking' => $this->parking,
            'floor' => $this->floor,
            'car_access' => filled($this->car_access) ? $this->car_access === '1' : null,
            'features' => $this->features,
            'road_distance' => $this->road_distance,
            'rainy_access' => $this->rainy_access,
            'transports' => $this->transports,
            'nearby' => $this->nearby,
            'nearby_note' => $this->nearby_note,
            'description' => $this->description,
            'is_featured' => $this->is_featured,
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
        ];
    }

    /**
     * Données modifiables par un VENDEUR : jamais le statut, le propriétaire, la mise en avant ni les champs SEO
     * (protection contre l'affectation de masse, en plus de la policy).
     *
     * @return array<string, mixed>
     */
    public function sellerPayload(): array
    {
        return collect($this->payload())->except(['is_featured', 'status', 'user_id', 'published_at', 'seo_title', 'seo_description'])->all();
    }

    /**
     * Aperçu des conditions (avertissements au-delà des limites de config/location.php) sans enregistrer.
     *
     * @return list<string>
     */
    public function conditionWarnings(): array
    {
        return (new Property([
            'type' => PropertyType::tryFrom($this->type) ?? PropertyType::Appartement,
            'deposit_months' => filled($this->deposit_months) ? (int) $this->deposit_months : null,
            'advance_months' => filled($this->advance_months) ? (int) $this->advance_months : null,
            'agency_fee_type' => $this->agency_fee_type ?: null,
            'agency_fee' => filled($this->agency_fee) ? (int) preg_replace('/\D/', '', (string) $this->agency_fee) : null,
        ]))->conditionWarnings();
    }

    /** Coût d'entrée estimé (affiché pendant la saisie). */
    public function entryCostPreview(): ?int
    {
        return (new Property([
            'type' => PropertyType::tryFrom($this->type) ?? PropertyType::Appartement,
            'price' => filled($this->price) ? (int) preg_replace('/\D/', '', (string) $this->price) : null,
            'deposit_months' => filled($this->deposit_months) ? (int) $this->deposit_months : null,
            'advance_months' => filled($this->advance_months) ? (int) $this->advance_months : null,
            'agency_fee_type' => $this->agency_fee_type ?: null,
            'agency_fee' => filled($this->agency_fee) ? (int) preg_replace('/\D/', '', (string) $this->agency_fee) : null,
        ]))->computeEntryCost();
    }
}
