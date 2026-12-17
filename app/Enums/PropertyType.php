<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PropertyType: string
{
    use HasOptions;

    case Appartement = 'appartement';
    case Maison = 'maison';
    case Villa = 'villa';
    case Studio = 'studio';
    case Terrain = 'terrain';
    case Bureau = 'bureau';
    case Magasin = 'magasin';

    public function label(): string
    {
        return match ($this) {
            self::Appartement => 'Appartement',
            self::Maison => 'Maison',
            self::Villa => 'Villa',
            self::Studio => 'Studio',
            self::Terrain => 'Terrain',
            self::Bureau => 'Bureau',
            self::Magasin => 'Magasin',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Appartement, self::Studio => 'building-office',
            self::Maison, self::Villa => 'home-modern',
            self::Terrain => 'map',
            self::Bureau => 'briefcase',
            self::Magasin => 'building-storefront',
        };
    }

    /** Un bien de ce type a-t-il des pièces (chambres, salles de bain…) ? */
    public function hasRooms(): bool
    {
        return ! in_array($this, [self::Terrain, self::Magasin], true);
    }
}
