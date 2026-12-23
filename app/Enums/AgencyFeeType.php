<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Frais d'agence : montant fixe (FCFA) ou nombre de mois de loyer. */
enum AgencyFeeType: string
{
    use HasOptions;

    case Montant = 'montant';
    case Mois = 'mois';

    public function label(): string
    {
        return match ($this) {
            self::Montant => 'Montant fixe (FCFA)',
            self::Mois => 'En mois de loyer',
        };
    }
}
