<?php

namespace Database\Factories;

use App\Enums\PropertyFeature;
use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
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
        $type = fake()->randomElement(PropertyType::rentable());
        $commune = fake()->randomElement(array_keys(self::AREAS));
        $area = self::AREAS[$commune];
        $quartier = fake()->randomElement($area['quartiers']);

        // "Riviera" est un quartier de Cocody (les communes sont celles de config/location.php)
        $communeName = $commune === 'Riviera' ? 'Cocody' : $commune;

        $rooms = match ($type) {
            PropertyType::Studio => 1,
            PropertyType::ChambreSalon => 2,
            PropertyType::Appartement => fake()->numberBetween(2, 5),
            PropertyType::MaisonBasse => fake()->numberBetween(2, 4),
            PropertyType::Villa, PropertyType::Duplex => fake()->numberBetween(4, 7),
            default => 2,
        };
        $bedrooms = max(1, $rooms - 1);
        $shortStay = $type === PropertyType::ResidenceMeublee;

        return [
            'title' => collect([$type->label(), $type->hasRoomVariants() ? $rooms.' pièces' : null])->filter()->join(' ').' à '.$quartier,
            'type' => $type,
            'rooms' => $rooms,
            'price' => $shortStay ? 0 : $this->rentFor($type),
            'nightly_price' => $shortStay ? fake()->randomElement([20_000, 25_000, 35_000, 50_000]) : null,
            'deposit_months' => $shortStay ? null : fake()->numberBetween(1, 3),
            'advance_months' => $shortStay ? null : fake()->numberBetween(1, 3),
            'agency_fee_type' => $shortStay ? null : 'mois',
            'agency_fee' => $shortStay ? null : 1,
            'available_from' => fake()->optional(0.2)->dateTimeBetween('+3 days', '+2 months'),
            'city' => 'Abidjan',
            'commune' => $communeName,
            'quartier' => $quartier,
            'address' => fake()->optional(0.5)->passthrough('Non loin de '.fake()->randomElement(['la pharmacie', 'l\'école', 'la station', 'l\'église', 'la mosquée', 'du supermarché'])),
            'latitude' => $area['lat'] + fake()->randomFloat(4, -0.015, 0.015),
            'longitude' => $area['lng'] + fake()->randomFloat(4, -0.015, 0.015),
            'bedrooms' => $bedrooms,
            'bathrooms' => max(1, $bedrooms - fake()->numberBetween(0, 1)),
            'living_rooms' => $type === PropertyType::Studio ? 0 : 1,
            'surface_m2' => $type === PropertyType::Studio ? fake()->numberBetween(20, 40) : $rooms * fake()->numberBetween(20, 35) + 10,
            'furnished' => $shortStay || fake()->boolean(20),
            'internal_toilets' => fake()->boolean(85),
            'kitchen' => fake()->randomElement(['interne', 'interne', 'externe']),
            'electricity_meter' => fake()->randomElement(['individuel', 'prepaye', 'partage']),
            'water_meter' => fake()->randomElement(['individuel', 'partage']),
            'security' => fake()->randomElements(['gardien', 'cloture', 'portail'], fake()->numberBetween(0, 3)),
            'parking' => fake()->boolean(50),
            'car_access' => fake()->boolean(80),
            'features' => fake()->randomElements(PropertyFeature::values(), fake()->numberBetween(1, 4)),
            'description' => fake()->paragraphs(3, true),
            'status' => PropertyStatus::Publie,
            'is_featured' => fake()->boolean(20),
            'published_at' => fake()->dateTimeBetween('-60 days', '-1 hour'),
        ];
    }

    /** Loyers mensuels réalistes (arrondis au 5 000 FCFA). */
    private function rentFor(PropertyType $type): int
    {
        [$min, $max] = match ($type) {
            PropertyType::Studio => [60_000, 150_000],
            PropertyType::ChambreSalon => [35_000, 80_000],
            PropertyType::Appartement => [150_000, 600_000],
            PropertyType::MaisonBasse => [80_000, 300_000],
            PropertyType::Villa => [500_000, 2_500_000],
            PropertyType::Duplex => [600_000, 2_000_000],
            default => [100_000, 300_000],
        };

        return (int) (round(fake()->numberBetween($min, $max) / 5_000) * 5_000);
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

    /** Annonce louée (en ligne N jours avec bandeau, puis redirigée). */
    public function rented(?\DateTimeInterface $at = null): static
    {
        return $this->state(fn () => ['status' => PropertyStatus::Loue, 'rented_at' => $at ?? now()->subDay()]);
    }

    /** Annonce archivée (ancienne vente, ancien type…). */
    public function archived(): static
    {
        return $this->state(fn () => ['status' => PropertyStatus::Archive, 'is_featured' => false]);
    }
}
