<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Équipements d'un bien — stockés dans la colonne JSON properties.features.
 */
enum PropertyFeature: string
{
    use HasOptions;

    case Parking = 'parking';
    case Piscine = 'piscine';
    case Gardien = 'gardien';
    case Climatisation = 'climatisation';
    case GroupeElectrogene = 'groupe_electrogene';
    case Forage = 'forage';
    case Jardin = 'jardin';
    case Balcon = 'balcon';
    case Ascenseur = 'ascenseur';
    case Wifi = 'wifi';

    public function label(): string
    {
        return match ($this) {
            self::Parking => 'Parking',
            self::Piscine => 'Piscine',
            self::Gardien => 'Gardien',
            self::Climatisation => 'Climatisation',
            self::GroupeElectrogene => 'Groupe électrogène',
            self::Forage => 'Forage',
            self::Jardin => 'Jardin',
            self::Balcon => 'Balcon',
            self::Ascenseur => 'Ascenseur',
            self::Wifi => 'Wi-Fi',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Parking => 'truck',
            self::Piscine => 'sparkles',
            self::Gardien => 'shield-check',
            self::Climatisation => 'sun',
            self::GroupeElectrogene => 'bolt',
            self::Forage => 'beaker',
            self::Jardin => 'globe-europe-africa',
            self::Balcon => 'square-2-stack',
            self::Ascenseur => 'arrows-up-down',
            self::Wifi => 'wifi',
        };
    }
}
