<?php

namespace Database\Factories;

use App\Enums\PricePeriod;
use App\Enums\PropertyFeature;
use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Property>
 */
class PropertyFactory extends Factory
{
    /** Quartiers par commune + coordonnées approximatives du centre de la commune. */
    public const AREAS = [
        'Cocody' => ['quartiers' => ['Angré 8e tranche', 'Deux Plateaux Vallons', 'Ambassades', 'Danga', 'Blockhauss', 'Saint-Jean'], 'lat' => 5.3600, 'lng' => -3.9900],
        'Riviera' => ['quartiers' => ['Riviera 2', 'Riviera 3', 'Riviera Palmeraie', 'Riviera Golf', 'Riviera Faya', 'M\'Pouto'], 'lat' => 5.3700, 'lng' => -3.9500],
        'Marcory' => ['quartiers' => ['Zone 4', 'Biétry', 'Marcory Résidentiel', 'Anoumabo', 'Remblais'], 'lat' => 5.3000, 'lng' => -3.9800],
        'Plateau' => ['quartiers' => ['Plateau Centre', 'Indénié', 'Cité Administrative'], 'lat' => 5.3230, 'lng' => -4.0170],
        'Yopougon' => ['quartiers' => ['Niangon Nord', 'Maroc', 'Sideci', 'Selmer', 'Toits Rouges'], 'lat' => 5.3450, 'lng' => -4.0800],
        'Bingerville' => ['quartiers' => ['Fêh Kessé', 'Cité Eloka', 'Akandjé', 'Gbagba'], 'lat' => 5.3550, 'lng' => -3.8900],
        'Koumassi' => ['quartiers' => ['Remblais', 'Sopim', 'Grand Campement'], 'lat' => 5.2950, 'lng' => -3.9500],
        'Port-Bouët' => ['quartiers' => ['Vridi', 'Gonzagueville', 'Jean Folly'], 'lat' => 5.2600, 'lng' => -3.9300],
        'Songon' => ['quartiers' => ['Songon Agban', 'Songon Kassemblé'], 'lat' => 5.3200, 'lng' => -4.2500],
    ];

    public function definition(): array
    {
        $type = fake()->randomElement(PropertyType::cases());
        $transaction = $type === PropertyType::Terrain
            ? TransactionType::Vente
            : fake()->randomElement([TransactionType::Location, TransactionType::Location, TransactionType::Vente]);

        $commune = fake()->randomElement(array_keys(self::AREAS));
        $area = self::AREAS[$commune];
        $quartier = fake()->randomElement($area['quartiers']);

        $bedrooms = match ($type) {
            PropertyType::Studio => 1,
            PropertyType::Appartement => fake()->numberBetween(1, 4),
            PropertyType::Maison => fake()->numberBetween(2, 5),
            PropertyType::Villa => fake()->numberBetween(3, 7),
            default => 0,
        };

        return [
            'title' => collect([$type->label(), $bedrooms ? ($bedrooms + 1).' pièces' : null])->filter()->join(' ').' à '.$quartier,
            'type' => $type,
            'transaction' => $transaction,
            'price' => $this->priceFor($type, $transaction),
            'price_period' => $transaction === TransactionType::Location ? PricePeriod::Mois : null,
            'city' => 'Abidjan',
            'commune' => $commune,
            'quartier' => $quartier,
            'address' => fake()->optional(0.5)->passthrough('Non loin de '.fake()->randomElement(['la pharmacie', 'l\'école', 'la station', 'l\'église', 'la mosquée', 'du supermarché'])),
            'latitude' => $area['lat'] + fake()->randomFloat(4, -0.015, 0.015),
            'longitude' => $area['lng'] + fake()->randomFloat(4, -0.015, 0.015),
            'bedrooms' => $bedrooms,
            'bathrooms' => $type->hasRooms() ? max(1, $bedrooms - fake()->numberBetween(0, 1)) : 0,
            'living_rooms' => $type->hasRooms() && $type !== PropertyType::Studio ? fake()->numberBetween(1, 2) : 0,
            'surface_m2' => $this->surfaceFor($type, $bedrooms),
            'furnished' => $transaction === TransactionType::Location && fake()->boolean(25),
            'features' => $type === PropertyType::Terrain
                ? []
                : fake()->randomElements(PropertyFeature::values(), fake()->numberBetween(2, 6)),
            'description' => fake()->paragraphs(3, true),
            'status' => PropertyStatus::Publie,
            'is_featured' => fake()->boolean(20),
            'published_at' => fake()->dateTimeBetween('-60 days', '-1 hour'),
        ];
    }

    private function priceFor(PropertyType $type, TransactionType $transaction): int
    {
        [$min, $max] = $transaction === TransactionType::Location
            ? match ($type) {
                PropertyType::Studio => [60_000, 150_000],
                PropertyType::Appartement => [150_000, 600_000],
                PropertyType::Maison => [200_000, 700_000],
                PropertyType::Villa => [500_000, 2_500_000],
                PropertyType::Bureau => [300_000, 1_500_000],
                PropertyType::Magasin => [100_000, 800_000],
                PropertyType::Terrain => [100_000, 500_000],
            }
            : match ($type) {
                PropertyType::Studio => [8_000_000, 20_000_000],
                PropertyType::Appartement => [25_000_000, 120_000_000],
                PropertyType::Maison => [30_000_000, 150_000_000],
                PropertyType::Villa => [80_000_000, 450_000_000],
                PropertyType::Bureau => [60_000_000, 300_000_000],
                PropertyType::Magasin => [20_000_000, 100_000_000],
                PropertyType::Terrain => [5_000_000, 80_000_000],
            };

        // Prix arrondis comme sur les vraies annonces (au 5 000 / 500 000 près)
        $step = $transaction === TransactionType::Location ? 5_000 : 500_000;

        return (int) (round(fake()->numberBetween($min, $max) / $step) * $step);
    }

    private function surfaceFor(PropertyType $type, int $bedrooms): int
    {
        return match ($type) {
            PropertyType::Studio => fake()->numberBetween(20, 40),
            PropertyType::Terrain => fake()->randomElement([300, 400, 500, 600, 1000, 2000]),
            PropertyType::Bureau, PropertyType::Magasin => fake()->numberBetween(30, 400),
            default => $bedrooms * fake()->numberBetween(25, 45) + 30,
        };
    }

    /* ------------------------------ États ------------------------------ */

    public function draft(): static
    {
        return $this->state(fn () => ['status' => PropertyStatus::Brouillon, 'published_at' => null, 'is_featured' => false]);
    }

    public function published(): static
    {
        return $this->state(fn () => ['status' => PropertyStatus::Publie, 'published_at' => now()->subDay()]);
    }

    public function featured(): static
    {
        return $this->state(fn () => ['is_featured' => true]);
    }

    public function forRent(): static
    {
        return $this->state(fn (array $attributes) => [
            'transaction' => TransactionType::Location,
            'type' => $attributes['type'] === PropertyType::Terrain ? PropertyType::Appartement : $attributes['type'],
            'price_period' => PricePeriod::Mois,
        ]);
    }

    public function forSale(): static
    {
        return $this->state(fn () => ['transaction' => TransactionType::Vente, 'price_period' => null, 'furnished' => false]);
    }
}
