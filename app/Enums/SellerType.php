<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum SellerType: string
{
    use HasOptions;

    case Particulier = 'particulier';
    case Agence = 'agence';

    public function label(): string
    {
        return match ($this) {
            self::Particulier => 'Particulier',
            self::Agence => 'Agence immobilière',
        };
    }
}
