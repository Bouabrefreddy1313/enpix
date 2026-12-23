<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Sécurité du logement (colonne JSON properties.security). */
enum SecurityFeature: string
{
    use HasOptions;

    case Gardien = 'gardien';
    case Cloture = 'cloture';
    case Portail = 'portail';

    public function label(): string
    {
        return match ($this) {
            self::Gardien => 'Gardien',
            self::Cloture => 'Clôture',
            self::Portail => 'Portail',
        };
    }
}
