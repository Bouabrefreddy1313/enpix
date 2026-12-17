<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PropertyStatus: string
{
    use HasOptions;

    case Brouillon = 'brouillon';
    case Publie = 'publie';
    case Reserve = 'reserve';
    case Loue = 'loue';
    case Vendu = 'vendu';

    public function label(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Publie => 'Publié',
            self::Reserve => 'Réservé',
            self::Loue => 'Loué',
            self::Vendu => 'Vendu',
        };
    }

    /** Variante du composant <x-badge>. */
    public function badge(): string
    {
        return match ($this) {
            self::Brouillon => 'neutral',
            self::Publie => 'success',
            self::Reserve => 'warning',
            self::Loue, self::Vendu => 'danger',
        };
    }
}
