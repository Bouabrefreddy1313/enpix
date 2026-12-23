<?php

namespace App\Services\Seo;

use App\Enums\PropertyStatus;
use App\Models\Guide;
use App\Models\Property;
use App\Support\MediaUrl;
use App\Support\Settings;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Données structurées schema.org (JSON-LD), rendues par <x-seo.schema>.
 * Jamais de JSON-LD écrit à la main dans les vues : tout passe par ce service.
 * Valide dans le test des résultats enrichis de Google (https://search.google.com/test/rich-results).
 */
final class SchemaBuilder
{
    /** Identifiants stables (@id) pour relier les objets entre eux. */
    public static function organizationId(): string
    {
        return url('/').'#organisation';
    }

    public static function websiteId(): string
    {
        return url('/').'#site';
    }

    /** Agence : Organization + RealEstateAgent (LocalBusiness), coordonnées identiques à la page Contact. */
    public function organization(): array
    {
        $address = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => Settings::get('agency.street'),
            'addressLocality' => Settings::get('agency.district') ?: Settings::get('agency.city', 'Abidjan'),
            'addressRegion' => 'Abidjan',
            'addressCountry' => Settings::get('agency.country', 'CI'),
        ]);

        $lat = Settings::get('agency.latitude');
        $lng = Settings::get('agency.longitude');

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => ['Organization', 'RealEstateAgent'],
            '@id' => self::organizationId(),
            'name' => Settings::get('agency.name'),
            'url' => url('/'),
            'logo' => url('/icons/icon-512.png'),
            'image' => url(Settings::get('seo.og_image', '/icons/icon-512.png')),
            'telephone' => Settings::phoneE164(),
            'email' => Settings::get('agency.email'),
            'address' => $address,
            'geo' => $lat && $lng ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $lat, 'longitude' => (float) $lng] : null,
            'areaServed' => array_map(fn (string $c) => ['@type' => 'City', 'name' => $c], array_values(config('location.communes'))),
            'priceRange' => 'FCFA',
            'openingHoursSpecification' => \App\Support\OpeningHours::configured() ? collect(\App\Support\OpeningHours::schedule())->filter()
                ->map(fn ($slot, $day) => ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/'.['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][$day], 'opens' => $slot[0], 'closes' => $slot[1]])
                ->values()->all() : null,
            'sameAs' => Settings::socialLinks() ?: null,
        ], fn ($v) => $v !== null && $v !== []);
    }

    /** Site + recherche interne (boîte de recherche dans les résultats Google). */
    public function website(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            '@id' => self::websiteId(),
            'name' => Settings::get('seo.site_name'),
            'url' => url('/'),
            'inLanguage' => 'fr-CI',
            'publisher' => ['@id' => self::organizationId()],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => url('/location').'?q={search_term_string}'],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * @param  list<array{name: string, url: string}>  $items
     */
    public function breadcrumbs(array $items): ?array
    {
        if (count($items) < 2) {
            return null;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (array $item, int $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $item['name'],
                'item' => $item['url'],
            ], $items, array_keys($items)),
        ];
    }

    /**
     * @param  list<array{q: string, a: string}>  $faq
     */
    public function faq(array $faq): ?array
    {
        if ($faq === []) {
            return null;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $item) => [
                '@type' => 'Question',
                'name' => $item['q'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => strip_tags($item['a'])],
            ], $faq),
        ];
    }

    /**
     * Annonce : RealEstateListing → logement (Apartment / House / SingleFamilyResidence) + Offer de location.
     *
     * @param  list<string>  $images  URL absolues
     */
    public function listing(Property $p, array $images, string $description): array
    {
        $rented = $p->status === PropertyStatus::Loue;
        $shortStay = $p->isShortStay();

        $amenities = array_merge(
            array_map(fn ($f) => \App\Enums\PropertyFeature::tryFrom($f)?->label(), $p->features ?? []),
            array_map(fn ($f) => \App\Enums\SecurityFeature::tryFrom($f)?->label(), $p->security ?? []),
            [$p->parking ? 'Parking' : null, $p->furnished ? 'Meublé' : null, $p->internal_toilets ? 'Toilettes internes' : null],
            [$p->electricity_meter?->label(), $p->water_meter?->label(), $p->kitchen?->label()],
        );

        $accommodation = array_filter([
            '@type' => $p->type->schemaType(),
            'name' => $p->title,
            'numberOfRooms' => $p->rooms,
            'numberOfBedrooms' => $p->bedrooms ?: null,
            'numberOfBathroomsTotal' => $p->bathrooms ?: null,
            'floorSize' => $p->surface_m2 ? ['@type' => 'QuantitativeValue', 'value' => $p->surface_m2, 'unitCode' => 'MTK'] : null,
            'floorLevel' => $p->floor !== null ? (string) $p->floor : null,
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $p->quartier,
                'addressLocality' => $p->commune,
                'addressRegion' => 'Abidjan',
                'addressCountry' => 'CI',
            ]),
            'geo' => $p->latitude && $p->longitude
                ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $p->latitude, 'longitude' => (float) $p->longitude]
                : null,
            'amenityFeature' => array_values(array_map(
                fn (string $name) => ['@type' => 'LocationFeatureSpecification', 'name' => $name, 'value' => true],
                array_values(array_filter($amenities)),
            )) ?: null,
            'petsAllowed' => null,
        ], fn ($v) => $v !== null && $v !== []);

        $offer = array_filter([
            '@type' => 'Offer',
            'price' => $shortStay ? $p->nightly_price : $p->price,
            'priceCurrency' => 'XOF',
            'businessFunction' => 'http://purl.org/goodrelations/v1#LeaseOut',
            'priceSpecification' => array_values(array_filter([
                [
                    '@type' => 'UnitPriceSpecification',
                    'price' => $shortStay ? $p->nightly_price : $p->price,
                    'priceCurrency' => 'XOF',
                    'unitCode' => $shortStay ? 'DAY' : 'MON',
                    'unitText' => $shortStay ? 'DAY' : 'MONTH',
                ],
                // Logement EnPix : frais d'agence réduits (une fois, à l'entrée)
                $p->offre_frais_reduits && ($fee = \App\Services\CoutEntree::pour($p)['agency_fee']) ? [
                    '@type' => 'PriceSpecification',
                    'name' => 'Frais d\'agence ('.\App\Support\Offre::pourcentageTexte().' d\'un mois de loyer)',
                    'price' => $fee,
                    'priceCurrency' => 'XOF',
                ] : null,
            ])),
            'availability' => $rented ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
            'availabilityStarts' => $p->available_from?->toDateString() ?? $p->published_at?->toDateString(),
            'url' => $p->url(),
            'seller' => ['@id' => self::organizationId()],
        ], fn ($v) => $v !== null);

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'RealEstateListing',
            '@id' => $p->url().'#annonce',
            'name' => $p->title,
            'description' => Str::limit(Str::squish($description), 500),
            'url' => $p->url(),
            'identifier' => $p->reference,
            'datePosted' => $p->published_at?->toIso8601String(),
            'dateModified' => $p->updated_at?->toIso8601String(),
            'image' => $images ?: null,
            'inLanguage' => 'fr-CI',
            'mainEntity' => $accommodation,
            'offers' => $offer,
            'provider' => ['@id' => self::organizationId()],
        ], fn ($v) => $v !== null && $v !== []);
    }

    /** Vidéo d'une annonce. */
    public function video(Media $video, Property $p): ?array
    {
        $thumbnail = $video->hasGeneratedConversion('poster') ? MediaUrl::conversion($video, 'poster') : $p->coverUrl('og');

        if (! $thumbnail) {
            return null; // Google exige une miniature
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'VideoObject',
            'name' => 'Visite vidéo : '.$p->title,
            'description' => Str::limit('Visite en vidéo — '.$p->title.', '.$p->type->label().' à louer à '.$p->location.'.', 300),
            'thumbnailUrl' => [$thumbnail],
            'uploadDate' => $video->created_at?->toIso8601String(),
            'contentUrl' => MediaUrl::original($video),
            'embedUrl' => $p->url(),
            'inLanguage' => 'fr-CI',
        ];
    }

    /** Guide (article de conseils). */
    public function article(Guide $guide): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            '@id' => $guide->url().'#article',
            'headline' => Str::limit($guide->title, 110, ''),
            'description' => $guide->metaDescription(),
            'image' => $guide->coverUrl() ? [$guide->coverUrl()] : null,
            'datePublished' => $guide->published_at?->toIso8601String(),
            'dateModified' => $guide->updated_at?->toIso8601String(),
            'author' => ['@type' => $guide->author ? 'Person' : 'Organization', 'name' => $guide->author?->name ?? Settings::get('agency.name')],
            'publisher' => ['@id' => self::organizationId()],
            'mainEntityOfPage' => $guide->url(),
            'inLanguage' => 'fr-CI',
            'wordCount' => $guide->wordCount(),
            'articleSection' => $guide->categoryLabel(),
        ], fn ($v) => $v !== null);
    }

    /**
     * Liste d'annonces (page de location).
     *
     * @param  iterable<Property>  $properties
     */
    public function itemList(iterable $properties, string $name): ?array
    {
        $items = [];
        $position = 1;

        foreach ($properties as $property) {
            $items[] = ['@type' => 'ListItem', 'position' => $position++, 'url' => $property->url(), 'name' => $property->title];
        }

        return $items === [] ? null : [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => $name,
            'numberOfItems' => count($items),
            'itemListElement' => $items,
        ];
    }
}
