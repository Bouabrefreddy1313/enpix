<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum DeviceType: string
{
    use HasOptions;

    case Mobile = 'mobile';
    case Tablette = 'tablette';
    case Desktop = 'desktop';

    public function label(): string
    {
        return match ($this) {
            self::Mobile => 'Mobile',
            self::Tablette => 'Tablette',
            self::Desktop => 'Ordinateur',
        };
    }
}
