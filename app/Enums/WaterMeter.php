<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum WaterMeter: string
{
    use HasOptions;

    case Individuel = 'individuel';
    case Partage = 'partage';

    public function label(): string
    {
        return match ($this) {
            self::Individuel => 'Compteur d\'eau individuel',
            self::Partage => 'Compteur d\'eau partagé',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Individuel => 'Individuel',
            self::Partage => 'Partagé',
        };
    }
}
