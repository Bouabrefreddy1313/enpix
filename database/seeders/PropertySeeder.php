<?php

namespace Database\Seeders;

use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Models\Property;
use Database\Factories\PropertyFactory;
use Database\Seeders\Support\PlaceholderImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class PropertySeeder extends Seeder
{
    /** Nombre de photos de galerie générées par bien (en plus de la couverture). */
    private const GALLERY_SIZE = 3;

    public function run(): void
    {
        if (Property::withTrashed()->exists()) {
            $this->command?->warn('Des annonces existent déjà : PropertySeeder ignoré (utilisez migrate:fresh --seed).');

            return;
        }

        // Conversions WebP générées immédiatement pendant le seed (pas besoin de queue:work)
        config(['media-library.queue_conversions_by_default' => false]);

        $tmpDir = storage_path('app/tmp/seed-images');
        File::ensureDirectoryExists($tmpDir);

        $bar = $this->command?->getOutput()->createProgressBar(count($this->listings()));
        $bar?->start();

        foreach ($this->listings() as $index => $data) {
            $area = PropertyFactory::AREAS[$data['quartier_area'] ?? $data['commune']] ?? PropertyFactory::AREAS[$data['commune']] ?? null;
            unset($data['quartier_area']);

            $property = Property::create([
                ...$data,
                'city' => $data['city'] ?? 'Abidjan',
                'latitude' => $area ? round($area['lat'] + (($index % 5) - 2) * 0.004, 7) : null,
                'longitude' => $area ? round($area['lng'] + (($index % 3) - 1) * 0.004, 7) : null,
                'published_at' => $data['status'] === PropertyStatus::Brouillon ? null : now()->subDays(40 - $index * 2)->setTime(9 + $index % 9, 15),
            ]);

            $this->attachImages($property, $tmpDir, $index);
            $bar?->advance();
        }

        $bar?->finish();
        $this->command?->newLine();

        File::deleteDirectory($tmpDir);
    }

    private function attachImages(Property $property, string $tmpDir, int $index): void
    {
        $caption = "{$property->type->label()} - {$property->commune}";

        $cover = PlaceholderImage::make("{$tmpDir}/{$property->id}-cover.jpg", $property->type, $caption, $index);
        $property->addMedia($cover)
            ->usingName($property->title)
            ->usingFileName($property->slug.'-cover.jpg')
            ->toMediaCollection('cover');

        $rooms = ['Salon', 'Chambre', 'Cuisine', 'Facade', 'Cour'];

        for ($i = 1; $i <= self::GALLERY_SIZE; $i++) {
            $label = $rooms[($index + $i) % count($rooms)].' - '.$property->quartier;
            $path = PlaceholderImage::make("{$tmpDir}/{$property->id}-{$i}.jpg", $property->type, $label, $index + $i);

            $property->addMedia($path)
                ->usingName("{$property->title} — photo {$i}")
                ->usingFileName("{$property->slug}-{$i}.jpg")
                ->toMediaCollection('images');
        }
    }

    /**
     * Logements à louer de démonstration (location uniquement).
     * Les données d'origine (dont d'anciennes ventes, terrains, bureaux) sont converties par toRental() :
     * ventes et anciens types ignorés ; période "jour" → résidence meublée ; parking / gardien → champs dédiés.
     *
     * @return list<array<string, mixed>>
     */
    private function listings(): array
    {
        return array_values(array_filter(array_map([$this, 'toRental'], [...$this->sourceListings(), ...$this->extraListings()])));
    }

    private function toRental(array $data): ?array
    {
        if (($data['transaction'] ?? 'location') === 'vente' || in_array($data['type'], ['terrain', 'bureau', 'magasin'], true)) {
            return null;
        }

        $nightly = ($data['price_period'] ?? 'mois') === 'jour';

        // Location à la nuit (résidence meublée) : retirée du site
        if ($nightly) {
            return null;
        }
        $features = $data['features'] ?? [];

        if ($data['type'] === 'maison') {
            $data['type'] = 'maison_basse';
        }

        // Ancienne commune "Riviera" : quartier de Cocody (coordonnées conservées)
        if ($data['commune'] === 'Riviera') {
            $data['quartier_area'] = 'Riviera';
            $data['commune'] = 'Cocody';
        }

        $data = [
            ...$data,
            'type' => $nightly ? 'residence_meublee' : $data['type'],
            'price' => $nightly ? 0 : $data['price'],
            'nightly_price' => $nightly ? $data['price'] : null,
            'deposit_months' => $nightly ? null : ($data['deposit_months'] ?? 2),
            'advance_months' => $nightly ? null : ($data['advance_months'] ?? 2),
            'agency_fee_type' => $nightly ? null : 'mois',
            'agency_fee' => $nightly ? null : ($data['agency_fee'] ?? 1),
            'rooms' => $data['rooms'] ?? ($data['type'] === 'studio' ? 1 : ($data['bedrooms'] ? $data['bedrooms'] + max(1, $data['living_rooms']) : null)),
            'parking' => in_array('parking', $features, true),
            'security' => array_values(array_filter([in_array('gardien', $features, true) ? 'gardien' : null, 'portail'])),
            'electricity_meter' => $data['electricity_meter'] ?? 'individuel',
            'water_meter' => $data['water_meter'] ?? 'individuel',
            'kitchen' => $data['kitchen'] ?? 'interne',
            'internal_toilets' => $data['internal_toilets'] ?? true,
            'features' => array_values(array_diff($features, ['parking', 'gardien'])),
        ];

        unset($data['transaction'], $data['price_period']);

        return $data;
    }

    /** @return list<array<string, mixed>> logements typiques d'Abidjan ajoutés pour la démonstration */
    private function extraListings(): array
    {
        return [
            [
                'title' => 'Chambre salon propre à Yopougon Maroc',
                'type' => 'chambre_salon', 'price' => 45_000, 'deposit_months' => 3, 'advance_months' => 3, 'agency_fee' => 1,
                'commune' => 'Yopougon', 'quartier' => 'Maroc', 'address' => 'Non loin du marché',
                'bedrooms' => 1, 'bathrooms' => 1, 'living_rooms' => 1, 'surface_m2' => 30, 'furnished' => false,
                'electricity_meter' => 'prepaye', 'water_meter' => 'partage', 'internal_toilets' => true, 'kitchen' => 'externe',
                'features' => [],
                'description' => "Chambre salon carrelée dans une cour commune calme. Douche et toilettes internes, compteur électrique prépayé individuel.

Proche des transports et du marché de Maroc.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Chambre salon neuve à Abobo Avocatier',
                'type' => 'chambre_salon', 'price' => 40_000, 'deposit_months' => 2, 'advance_months' => 2, 'agency_fee' => 1,
                'commune' => 'Abobo', 'quartier' => 'Avocatier', 'address' => null,
                'bedrooms' => 1, 'bathrooms' => 1, 'living_rooms' => 1, 'surface_m2' => 28, 'furnished' => false,
                'features' => [],
                'description' => "Chambre salon neuve jamais habitée, peinture fraîche, carreaux au sol. Compteurs individuels eau et électricité.

Rue praticable toute l'année.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Duplex 5 pièces avec piscine à Cocody Angré',
                'type' => 'duplex', 'price' => 900_000, 'rooms' => 5,
                'commune' => 'Cocody', 'quartier' => 'Angré 8e tranche', 'address' => null,
                'bedrooms' => 4, 'bathrooms' => 4, 'living_rooms' => 1, 'surface_m2' => 260, 'furnished' => false,
                'features' => ['parking', 'gardien', 'piscine', 'climatisation', 'groupe_electrogene', 'forage'],
                'description' => "Duplex moderne de 5 pièces dans une résidence fermée avec piscine commune. Quatre chambres en suite, grand salon double hauteur, cuisine équipée.

Gardiennage 24h/24, groupe électrogène et forage.",
                'status' => PropertyStatus::Publie, 'is_featured' => true,
            ],
            [
                'title' => 'Studio meublé à Marcory Zone 4',
                'type' => 'studio', 'price' => 120_000, 'deposit_months' => 2, 'advance_months' => 1, 'agency_fee' => 1,
                'commune' => 'Marcory', 'quartier' => 'Zone 4', 'address' => 'Rue du Dr Blanchard',
                'bedrooms' => 1, 'bathrooms' => 1, 'living_rooms' => 0, 'surface_m2' => 32, 'furnished' => true,
                'features' => ['climatisation', 'wifi', 'gardien'],
                'description' => "Studio meublé et climatisé idéal pour un jeune actif. Kitchenette équipée, douche moderne, wifi inclus.

Quartier animé, proche des restaurants et commerces de la Zone 4.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Maison basse 3 pièces avec cour à Koumassi',
                'type' => 'maison_basse', 'price' => 150_000, 'rooms' => 3,
                'commune' => 'Koumassi', 'quartier' => 'Remblais', 'address' => null,
                'bedrooms' => 2, 'bathrooms' => 1, 'living_rooms' => 1, 'surface_m2' => 85, 'furnished' => false,
                'water_meter' => 'partage',
                'features' => ['gardien'],
                'description' => "Maison basse de 3 pièces avec cour privée. Deux chambres, un salon, douche et toilettes internes, cuisine interne.

Compteur électrique individuel, eau partagée avec la cour.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function sourceListings(): array
    {
        return [
            [
                'title' => 'Appartement 3 pièces lumineux à Riviera 3',
                'type' => 'appartement', 'transaction' => 'location', 'price' => 300_000, 'price_period' => 'mois',
                'commune' => 'Riviera', 'quartier' => 'Riviera 3', 'address' => 'Derrière la pharmacie Les Oscars',
                'bedrooms' => 2, 'bathrooms' => 2, 'living_rooms' => 1, 'surface_m2' => 95, 'furnished' => false,
                'features' => ['parking', 'gardien', 'climatisation', 'forage', 'balcon'],
                'description' => "Bel appartement de 3 pièces au 2e étage d'une résidence calme et sécurisée. Grand séjour lumineux ouvrant sur un balcon, cuisine équipée, deux chambres climatisées avec placards et salles d'eau attenantes.\n\nForage, gardien 24h/24 et parking dans la cour. Proche des commerces et des écoles de la Riviera 3.\n\nConditions : 2 mois de caution, 2 mois d'avance, 1 mois de frais d'agence.",
                'status' => PropertyStatus::Publie, 'is_featured' => true,
            ],
            [
                'title' => 'Villa duplex 5 chambres avec piscine aux Ambassades',
                'type' => 'villa', 'transaction' => 'vente', 'price' => 350_000_000, 'price_period' => null,
                'commune' => 'Cocody', 'quartier' => 'Ambassades', 'address' => 'Rue des Jardins',
                'bedrooms' => 5, 'bathrooms' => 6, 'living_rooms' => 2, 'surface_m2' => 480, 'furnished' => false,
                'features' => ['parking', 'piscine', 'gardien', 'climatisation', 'groupe_electrogene', 'forage', 'jardin', 'balcon'],
                'description' => "Magnifique villa duplex de standing sur un terrain de 900 m² dans le quartier prisé des Ambassades. Rez-de-chaussée : double séjour, salle à manger, cuisine américaine équipée, chambre d'amis et bureau. Étage : 4 chambres en suite dont une suite parentale avec dressing.\n\nPiscine, jardin paysager, dépendance pour le personnel, garage 3 véhicules, groupe électrogène et forage.\n\nTitre foncier (ACD) disponible.",
                'status' => PropertyStatus::Publie, 'is_featured' => true,
            ],
            [
                'title' => 'Studio meublé tout confort aux Deux Plateaux',
                'type' => 'studio', 'transaction' => 'location', 'price' => 25_000, 'price_period' => 'jour',
                'commune' => 'Cocody', 'quartier' => 'Deux Plateaux Vallons', 'address' => null,
                'bedrooms' => 1, 'bathrooms' => 1, 'living_rooms' => 0, 'surface_m2' => 35, 'furnished' => true,
                'features' => ['climatisation', 'wifi', 'gardien', 'parking'],
                'description' => "Studio meublé moderne idéal pour un court séjour à Abidjan. Lit queen size, coin salon avec TV (Canal+), kitchenette équipée, salle d'eau avec eau chaude.\n\nWi-Fi haut débit inclus, ménage 2 fois par semaine, parking sécurisé. À 5 minutes des restaurants et supermarchés des Vallons.\n\nTarif dégressif à partir d'une semaine.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Maison basse 4 pièces à Niangon Nord',
                'type' => 'maison', 'transaction' => 'location', 'price' => 150_000, 'price_period' => 'mois',
                'commune' => 'Yopougon', 'quartier' => 'Niangon Nord', 'address' => 'Non loin de la station Shell',
                'bedrooms' => 3, 'bathrooms' => 2, 'living_rooms' => 1, 'surface_m2' => 140, 'furnished' => false,
                'features' => ['parking', 'forage', 'jardin'],
                'description' => "Maison basse de 4 pièces dans une cour individuelle. Trois chambres dont une avec douche interne, grand salon, cuisine, deux toilettes.\n\nCour carrelée pouvant accueillir deux véhicules, petit jardin, forage. Quartier calme, accès facile aux gbakas et taxis.\n\nCompteurs individuels (CIE / SODECI).",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Terrain 500 m² avec ACD à Bingerville',
                'type' => 'terrain', 'transaction' => 'vente', 'price' => 25_000_000, 'price_period' => null,
                'commune' => 'Bingerville', 'quartier' => 'Fêh Kessé', 'address' => 'À 800 m de la voie principale',
                'bedrooms' => 0, 'bathrooms' => 0, 'living_rooms' => 0, 'surface_m2' => 500, 'furnished' => false,
                'features' => [],
                'description' => "Terrain de 500 m² bien plat, borné et clôturé, situé dans un lotissement approuvé de Fêh Kessé. Document : ACD.\n\nZone en plein développement, électricité et eau à proximité. Idéal pour construction d'une villa ou d'un immeuble R+2.\n\nVisite possible tous les jours sur rendez-vous.",
                'status' => PropertyStatus::Publie, 'is_featured' => true,
            ],
            [
                'title' => 'Plateau de bureaux 120 m² au cœur du Plateau',
                'type' => 'bureau', 'transaction' => 'location', 'price' => 1_200_000, 'price_period' => 'mois',
                'commune' => 'Plateau', 'quartier' => 'Plateau Centre', 'address' => 'Avenue Chardy',
                'bedrooms' => 0, 'bathrooms' => 2, 'living_rooms' => 0, 'surface_m2' => 120, 'furnished' => false,
                'features' => ['parking', 'climatisation', 'groupe_electrogene', 'ascenseur', 'wifi', 'gardien'],
                'description' => "Plateau de bureaux de 120 m² au 6e étage d'un immeuble de standing avec vue sur la lagune Ébrié. Open space, 3 bureaux fermés, salle de réunion, kitchenette et 2 sanitaires.\n\nClimatisation centrale, fibre optique, groupe électrogène, ascenseurs et sécurité 24h/24. 2 places de parking en sous-sol incluses.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Magasin 80 m² sur grande voie à Koumassi',
                'type' => 'magasin', 'transaction' => 'location', 'price' => 350_000, 'price_period' => 'mois',
                'commune' => 'Koumassi', 'quartier' => 'Remblais', 'address' => 'Boulevard du 7 Décembre',
                'bedrooms' => 0, 'bathrooms' => 1, 'living_rooms' => 0, 'surface_m2' => 80, 'furnished' => false,
                'features' => ['parking'],
                'description' => "Magasin de 80 m² en bordure de grande voie, très fort passage piéton et automobile. Grande vitrine, rideau métallique, arrière-boutique et toilette.\n\nConvient pour boutique, pharmacie, agence ou showroom.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Appartement 4 pièces standing en Zone 4',
                'type' => 'appartement', 'transaction' => 'location', 'price' => 450_000, 'price_period' => 'mois',
                'commune' => 'Marcory', 'quartier' => 'Zone 4', 'address' => 'Rue Paul Langevin',
                'bedrooms' => 3, 'bathrooms' => 3, 'living_rooms' => 1, 'surface_m2' => 140, 'furnished' => false,
                'features' => ['parking', 'gardien', 'climatisation', 'groupe_electrogene', 'ascenseur', 'balcon'],
                'description' => "Appartement de standing de 4 pièces dans une résidence récente avec ascenseur. Trois chambres en suite, grand séjour, cuisine équipée avec cellier, balcon filant.\n\nGroupe électrogène pour les parties communes, gardiennage, parking. À proximité immédiate des restaurants et commerces de la Zone 4.",
                'status' => PropertyStatus::Publie, 'is_featured' => true,
            ],
            [
                'title' => 'Villa basse 4 chambres à la Riviera Palmeraie',
                'type' => 'villa', 'transaction' => 'vente', 'price' => 120_000_000, 'price_period' => null,
                'commune' => 'Riviera', 'quartier' => 'Riviera Palmeraie', 'address' => null,
                'bedrooms' => 4, 'bathrooms' => 3, 'living_rooms' => 1, 'surface_m2' => 260, 'furnished' => false,
                'features' => ['parking', 'gardien', 'forage', 'jardin', 'climatisation'],
                'description' => "Villa basse de 5 pièces sur un terrain de 600 m² entièrement clôturé. Quatre chambres dont deux en suite, salon spacieux, cuisine fermée, buanderie.\n\nJardin arboré, forage, garage pour deux véhicules, maison de gardien. Titre foncier.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Duplex 6 pièces à Angré 8e tranche',
                'type' => 'maison', 'transaction' => 'location', 'price' => 800_000, 'price_period' => 'mois',
                'commune' => 'Cocody', 'quartier' => 'Angré 8e tranche', 'address' => 'Près du carrefour Prière',
                'bedrooms' => 5, 'bathrooms' => 4, 'living_rooms' => 2, 'surface_m2' => 320, 'furnished' => false,
                'features' => ['parking', 'gardien', 'climatisation', 'groupe_electrogene', 'forage', 'jardin', 'balcon'],
                'description' => "Spacieux duplex de 6 pièces dans un quartier résidentiel calme. Rez-de-chaussée : double salon, cuisine équipée, chambre d'amis. Étage : 4 chambres dont la suite parentale avec terrasse.\n\nGroupe électrogène, forage, cour pavée 3 véhicules, logement de gardien.",
                'status' => PropertyStatus::Publie, 'is_featured' => true,
            ],
            [
                'title' => 'Studio neuf à Selmer',
                'type' => 'studio', 'transaction' => 'location', 'price' => 60_000, 'price_period' => 'mois',
                'commune' => 'Yopougon', 'quartier' => 'Selmer', 'address' => null,
                'bedrooms' => 1, 'bathrooms' => 1, 'living_rooms' => 0, 'surface_m2' => 25, 'furnished' => false,
                'features' => ['forage'],
                'description' => "Studio neuf dans une cour commune propre et calme : pièce principale carrelée, coin cuisine, douche et toilette internes.\n\nCompteur CIE prépayé individuel. Proche du marché et des transports.\n\n2 mois de caution, 2 mois d'avance.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Appartement 2 pièces meublé à Biétry',
                'type' => 'appartement', 'transaction' => 'location', 'price' => 35_000, 'price_period' => 'jour',
                'commune' => 'Marcory', 'quartier' => 'Biétry', 'address' => 'À 2 min de la plage de Biétry',
                'bedrooms' => 1, 'bathrooms' => 1, 'living_rooms' => 1, 'surface_m2' => 60, 'furnished' => true,
                'features' => ['climatisation', 'wifi', 'parking', 'gardien', 'groupe_electrogene', 'piscine'],
                'description' => "Appartement meublé haut de gamme dans une résidence avec piscine. Chambre climatisée, salon avec TV et Canal+, cuisine entièrement équipée, linge de maison fourni.\n\nWi-Fi illimité, groupe électrogène, sécurité 24h/24. Parfait pour séjours professionnels ou vacances.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Terrain 1 000 m² à Songon Agban',
                'type' => 'terrain', 'transaction' => 'vente', 'price' => 15_000_000, 'price_period' => null,
                'commune' => 'Songon', 'quartier' => 'Songon Agban', 'address' => null,
                'bedrooms' => 0, 'bathrooms' => 0, 'living_rooms' => 0, 'surface_m2' => 1000, 'furnished' => false,
                'features' => [],
                'description' => "Grand terrain de 1 000 m² (2 lots de 500 m²) dans un lotissement villageois approuvé. Attestation villageoise et lettre d'attribution disponibles.\n\nIdéal pour investissement ou projet de résidence secondaire. Possibilité de paiement échelonné.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Villa 5 chambres avec piscine à la Riviera Golf',
                'type' => 'villa', 'transaction' => 'location', 'price' => 2_000_000, 'price_period' => 'mois',
                'commune' => 'Riviera', 'quartier' => 'Riviera Golf', 'address' => 'Proche du Golf Club',
                'bedrooms' => 5, 'bathrooms' => 5, 'living_rooms' => 2, 'surface_m2' => 420, 'furnished' => false,
                'features' => ['parking', 'piscine', 'gardien', 'climatisation', 'groupe_electrogene', 'forage', 'jardin', 'balcon', 'wifi'],
                'description' => "Villa d'exception à proximité du Golf Club : 5 chambres en suite, double séjour cathédrale, cuisine équipée avec arrière-cuisine, bureau.\n\nPiscine à débordement, jardin tropical, dépendances, groupe électrogène automatique. Idéale pour expatriés ou résidence de direction.",
                'status' => PropertyStatus::Publie, 'is_featured' => true,
            ],
            [
                'title' => 'Appartement 3 pièces à Koumassi Sopim',
                'type' => 'appartement', 'transaction' => 'location', 'price' => 180_000, 'price_period' => 'mois',
                'commune' => 'Koumassi', 'quartier' => 'Sopim', 'address' => null,
                'bedrooms' => 2, 'bathrooms' => 1, 'living_rooms' => 1, 'surface_m2' => 75, 'furnished' => false,
                'features' => ['gardien', 'balcon'],
                'description' => "Appartement de 3 pièces au 1er étage : deux chambres avec placards, salon, cuisine, salle de bain.\n\nImmeuble gardienné, proche du grand marché de Koumassi et des axes vers Marcory et le Plateau.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Maison 5 pièces à vendre à Gonzagueville',
                'type' => 'maison', 'transaction' => 'vente', 'price' => 45_000_000, 'price_period' => null,
                'commune' => 'Port-Bouët', 'quartier' => 'Gonzagueville', 'address' => null,
                'bedrooms' => 4, 'bathrooms' => 2, 'living_rooms' => 1, 'surface_m2' => 180, 'furnished' => false,
                'features' => ['parking', 'forage', 'jardin'],
                'description' => "Maison de 5 pièces sur un terrain de 400 m² avec ACD. Quatre chambres, grand salon, cuisine, deux salles d'eau, terrasse couverte.\n\nÀ 10 minutes de l'aéroport Félix Houphouët-Boigny. Bon investissement locatif.",
                'status' => PropertyStatus::Reserve, 'is_featured' => false,
            ],
            [
                'title' => 'Bureaux open space 200 m² aux Deux Plateaux',
                'type' => 'bureau', 'transaction' => 'location', 'price' => 650_000, 'price_period' => 'mois',
                'commune' => 'Cocody', 'quartier' => 'Deux Plateaux Vallons', 'address' => 'Boulevard Latrille',
                'bedrooms' => 0, 'bathrooms' => 2, 'living_rooms' => 0, 'surface_m2' => 200, 'furnished' => false,
                'features' => ['parking', 'climatisation', 'groupe_electrogene', 'wifi', 'gardien'],
                'description' => "Espace de bureaux en open space de 200 m² sur le boulevard Latrille, modulable selon vos besoins. Climatisation, faux plafond, câblage réseau, deux sanitaires.\n\nParking client devant l'immeuble, groupe électrogène, gardiennage.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Appartement haut standing 4 pièces vue lagune au Plateau',
                'type' => 'appartement', 'transaction' => 'vente', 'price' => 150_000_000, 'price_period' => null,
                'commune' => 'Plateau', 'quartier' => 'Indénié', 'address' => null,
                'bedrooms' => 3, 'bathrooms' => 3, 'living_rooms' => 1, 'surface_m2' => 165, 'furnished' => false,
                'features' => ['parking', 'gardien', 'climatisation', 'groupe_electrogene', 'ascenseur', 'balcon'],
                'description' => "Appartement de 4 pièces au 9e étage avec vue panoramique sur la lagune Ébrié et la baie de Cocody. Finitions haut de gamme, cuisine italienne, trois suites.\n\nRésidence sécurisée avec ascenseurs, groupe électrogène et deux places de parking. Vendu avec titre foncier.",
                'status' => PropertyStatus::Vendu, 'is_featured' => false,
            ],
            [
                'title' => 'Villa 4 pièces neuve à Bingerville',
                'type' => 'villa', 'transaction' => 'location', 'price' => 400_000, 'price_period' => 'mois',
                'commune' => 'Bingerville', 'quartier' => 'Cité Eloka', 'address' => null,
                'bedrooms' => 3, 'bathrooms' => 3, 'living_rooms' => 1, 'surface_m2' => 200, 'furnished' => false,
                'features' => ['parking', 'gardien', 'forage', 'jardin', 'climatisation'],
                'description' => "Villa neuve jamais habitée de 4 pièces dans une cité sécurisée. Trois chambres en suite, salon spacieux, cuisine américaine, cour avec jardin.\n\nAccès rapide à la Riviera par le nouveau boulevard. Cadre verdoyant et calme.",
                'status' => PropertyStatus::Publie, 'is_featured' => false,
            ],
            [
                'title' => 'Terrain 600 m² à M\'Pouto',
                'type' => 'terrain', 'transaction' => 'vente', 'price' => 60_000_000, 'price_period' => null,
                'commune' => 'Riviera', 'quartier' => 'M\'Pouto', 'address' => null,
                'bedrooms' => 0, 'bathrooms' => 0, 'living_rooms' => 0, 'surface_m2' => 600, 'furnished' => false,
                'features' => [],
                'description' => "Terrain de 600 m² avec ACD dans un quartier résidentiel en pleine expansion entre la Riviera et Bingerville. Voirie bitumée, réseaux CIE et SODECI disponibles.\n\nAnnonce en cours de préparation.",
                'status' => PropertyStatus::Brouillon, 'is_featured' => false,
            ],
        ];
    }
}
