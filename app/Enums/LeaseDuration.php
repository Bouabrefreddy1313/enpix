<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Durée de location : longue durée (loyer mensuel) ou courte durée (prix par nuit, résidence meublée). */
enum LeaseDuration: string
{
    use HasOptions;

    case Longue = 'longue_duree';
    case Courte = 'courte_duree';

    public function label(): string
    {
        return match ($this) {
            self::Longue => 'Longue durée',
            self::Courte => 'Courte durée',
        };
    }
}
