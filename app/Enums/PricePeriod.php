<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PricePeriod: string
{
    use HasOptions;

    case Jour = 'jour';
    case Mois = 'mois';
    case An = 'an';

    public function label(): string
    {
        return match ($this) {
            self::Jour => 'Par jour',
            self::Mois => 'Par mois',
            self::An => 'Par an',
        };
    }

    /** Suffixe affiché après le prix : "150 000 FCFA / mois". */
    public function suffix(): string
    {
        return $this->value;
    }
}
