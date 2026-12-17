<?php

namespace App\Livewire\Forms;

use App\Enums\PricePeriod;
use App\Enums\PropertyFeature;
use App\Enums\PropertyType;
use App\Enums\TransactionType;
use App\Models\Property;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Champs de l'annonce + règles de validation regroupées par étape du formulaire.
 * (Avec Livewire, ce Form object joue le rôle d'un Form Request.)
 */
class PropertyForm extends Form
{
    // Étape 1 — Infos générales
    public string $title = '';

    public string $type = '';

    public string $transaction = 'location';

    public int|string|null $price = null;

    public ?string $price_period = 'mois';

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

    /** @var list<string> */
    public array $features = [];

    // Étape 5 — Description & publication
    public string $description = '';

    public bool $is_featured = false;

    public function setProperty(Property $property): void
    {
        $this->fill([
            'title' => $property->title,
            'type' => $property->type->value,
            'transaction' => $property->transaction->value,
            'price' => $property->price,
            'price_period' => $property->price_period?->value,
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
            'features' => $property->features ?? [],
            'description' => $property->description,
            'is_featured' => $property->is_featured,
        ]);
    }

    /** Nettoie les saisies avant validation ("150 000" → 150000, champs vides → null…). */
    public function normalize(): void
    {
        $this->title = trim($this->title);
        $this->quartier = trim($this->quartier);
        $this->address = filled($this->address) ? trim($this->address) : null;
        $this->price = filled($this->price) ? (int) preg_replace('/\D/', '', (string) $this->price) : null;

        foreach (['latitude', 'longitude'] as $coord) {
            $this->{$coord} = filled($this->{$coord}) ? str_replace(',', '.', (string) $this->{$coord}) : null;
        }

        foreach (['bedrooms', 'bathrooms', 'living_rooms'] as $field) {
            $this->{$field} = filled($this->{$field}) ? $this->{$field} : 0;
        }

        $this->surface_m2 = filled($this->surface_m2) ? $this->surface_m2 : null;

        if ($this->transaction === TransactionType::Vente->value) {
            $this->price_period = null;
        }

        // Terrain / magasin : pas de pièces
        if ($this->type !== '' && ! PropertyType::from($this->type)->hasRooms()) {
            $this->bedrooms = $this->bathrooms = $this->living_rooms = 0;
        }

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
                    'type' => ['required', Rule::enum(PropertyType::class)],
                    'transaction' => ['required', Rule::enum(TransactionType::class)],
                    'price' => ['required', 'integer', 'min:1', 'max:1000000000000'],
                    'price_period' => [
                        Rule::requiredIf(fn () => $this->transaction === TransactionType::Location->value),
                        'nullable',
                        Rule::enum(PricePeriod::class),
                    ],
                ],
                2 => [
                    'city' => ['required', 'string', 'max:100'],
                    'commune' => ['required', 'string', Rule::in(config('immo.communes'))],
                    'quartier' => ['required', 'string', 'max:150'],
                    'address' => ['nullable', 'string', 'max:255'],
                    'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:form.longitude'],
                    'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:form.latitude'],
                ],
                3 => [
                    'bedrooms' => ['required', 'integer', 'min:0', 'max:50'],
                    'bathrooms' => ['required', 'integer', 'min:0', 'max:50'],
                    'living_rooms' => ['required', 'integer', 'min:0', 'max:20'],
                    'surface_m2' => ['nullable', 'integer', 'min:1', 'max:10000000'],
                    'furnished' => ['boolean'],
                    'features' => ['array'],
                    'features.*' => [Rule::enum(PropertyFeature::class)],
                ],
                5 => [
                    'description' => ['required', 'string', 'min:30', 'max:10000'],
                    'is_featured' => ['boolean'],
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
            'type' => 'type de bien',
            'transaction' => 'type de transaction',
            'price' => 'prix',
            'price_period' => 'périodicité',
            'city' => 'ville',
            'commune' => 'commune',
            'quartier' => 'quartier',
            'address' => 'adresse',
            'latitude' => 'latitude',
            'longitude' => 'longitude',
            'bedrooms' => 'chambres',
            'bathrooms' => 'salles de bain',
            'living_rooms' => 'salons',
            'surface_m2' => 'surface',
            'features' => 'équipements',
            'features.*' => 'équipement',
            'description' => 'description',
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

    /** Données à enregistrer sur le modèle. */
    public function payload(): array
    {
        return [
            'title' => $this->title,
            'type' => $this->type,
            'transaction' => $this->transaction,
            'price' => (int) $this->price,
            'price_period' => $this->price_period,
            'city' => $this->city,
            'commune' => $this->commune,
            'quartier' => $this->quartier,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'bedrooms' => (int) $this->bedrooms,
            'bathrooms' => (int) $this->bathrooms,
            'living_rooms' => (int) $this->living_rooms,
            'surface_m2' => $this->surface_m2 !== null ? (int) $this->surface_m2 : null,
            'furnished' => $this->furnished,
            'features' => $this->features,
            'description' => $this->description,
            'is_featured' => $this->is_featured,
        ];
    }

    /**
     * Données modifiables par un VENDEUR : jamais le statut, le propriétaire ni la mise en avant
     * (protection contre l'affectation de masse, en plus de la policy).
     *
     * @return array<string, mixed>
     */
    public function sellerPayload(): array
    {
        return collect($this->payload())->except(['is_featured', 'status', 'user_id', 'published_at'])->all();
    }
}
