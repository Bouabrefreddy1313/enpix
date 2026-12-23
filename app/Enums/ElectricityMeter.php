<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ElectricityMeter: string
{
    use HasOptions;

    case Individuel = 'individuel';
    case Partage = 'partage';
    case Prepaye = 'prepaye';

    public function label(): string
    {
        return match ($this) {
            self::Individuel => 'Compteur électrique individuel',
            self::Partage => 'Compteur électrique partagé',
            self::Prepaye => 'Compteur électrique prépayé',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Individuel => 'Individuel',
            self::Partage => 'Partagé',
            self::Prepaye => 'Prépayé',
        };
    }
}
