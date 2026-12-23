<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Types de logements à louer (vocabulaire ivoirien).
 *
 * Terrain, bureau et magasin ne sont plus proposés : ces valeurs restent lisibles uniquement pour
 * les annonces ARCHIVÉES (conservées en base, jamais visibles). Voir options() / rentable().
 */
enum PropertyType: string
{
    use HasOptions {
        options as private allOptions;
        values as private allValues;
    }

    case Studio = 'studio';
    case ChambreSalon = 'chambre_salon';
    case Appartement = 'appartement';
    case MaisonBasse = 'maison_basse';
    case Villa = 'villa';
    case Duplex = 'duplex';
    case ResidenceMeublee = 'residence_meublee';

    // Anciennes valeurs (annonces archivées uniquement)
    case Terrain = 'terrain';
    case Bureau = 'bureau';
    case Magasin = 'magasin';

    public function label(): string
    {
        return match ($this) {
            self::Studio => 'Studio',
            self::ChambreSalon => 'Chambre salon',
            self::Appartement => 'Appartement',
            self::MaisonBasse => 'Maison basse',
            self::Villa => 'Villa',
            self::Duplex => 'Duplex',
            self::ResidenceMeublee => 'Résidence meublée',
            self::Terrain => 'Terrain',
            self::Bureau => 'Bureau',
            self::Magasin => 'Magasin',
        };
    }

    /** "Appartements", "Chambres salon"… (titres des pages commune / type). */
    public function plural(): string
    {
        return match ($this) {
            self::Studio => 'Studios',
            self::ChambreSalon => 'Chambres salon',
            self::Appartement => 'Appartements',
            self::MaisonBasse => 'Maisons basses',
            self::Villa => 'Villas',
            self::Duplex => 'Duplex',
            self::ResidenceMeublee => 'Résidences meublées',
            default => $this->label().'s',
        };
    }

    /** Genre grammatical pour les textes ("un studio", "une villa"). */
    public function isFeminine(): bool
    {
        return in_array($this, [self::ChambreSalon, self::MaisonBasse, self::Villa, self::ResidenceMeublee], true);
    }

    /** Slug d'URL stable : /location/appartement, /location/cocody/chambre-salon. */
    public function slug(): string
    {
        return str_replace('_', '-', $this->value);
    }

    public static function fromSlug(string $slug): ?self
    {
        $type = self::tryFrom(str_replace('-', '_', $slug));

        return $type?->isRentable() ? $type : null;
    }

    /** Types proposés à la location (la résidence meublée a été retirée : ancien type, conservé pour la base). */
    public function isRentable(): bool
    {
        return ! in_array($this, [self::Terrain, self::Bureau, self::Magasin, self::ResidenceMeublee], true);
    }

    /** Le nombre de pièces fait partie des pages SEO (/location/cocody/appartement-3-pieces). */
    public function hasRoomVariants(): bool
    {
        return in_array($this, [self::Appartement, self::MaisonBasse, self::Villa, self::Duplex], true);
    }

    /** Location courte durée (prix par nuit). */
    public function isShortStay(): bool
    {
        return $this === self::ResidenceMeublee;
    }

    /** Objet schema.org du logement (RealEstateListing → itemOffered). */
    public function schemaType(): string
    {
        return match ($this) {
            self::Villa => 'SingleFamilyResidence',
            self::MaisonBasse, self::Duplex => 'House',
            default => 'Apartment',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Studio, self::ChambreSalon, self::Appartement, self::ResidenceMeublee => 'building-office',
            self::MaisonBasse, self::Villa, self::Duplex => 'home-modern',
            self::Terrain => 'map',
            self::Bureau => 'briefcase',
            self::Magasin => 'building-storefront',
        };
    }

    /** Tous les logements ont des pièces (les anciens types non). */
    public function hasRooms(): bool
    {
        return $this->isRentable();
    }

    /** Pièces par défaut (studio = 1, chambre salon = 2). */
    public function defaultRooms(): ?int
    {
        return match ($this) {
            self::Studio => 1,
            self::ChambreSalon => 2,
            default => null,
        };
    }

    /** @return list<self> types proposés (formulaires, filtres, pages SEO) */
    public static function rentable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $t) => $t->isRentable()));
    }

    /** @return array<string, string> [valeur => libellé] — types proposés uniquement. */
    public static function options(): array
    {
        return collect(self::rentable())->mapWithKeys(fn (self $t) => [$t->value => $t->label()])->all();
    }

    /** @return list<string> valeurs proposées (validation). */
    public static function values(): array
    {
        return array_column(self::rentable(), 'value');
    }
}
