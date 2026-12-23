<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Kitchen: string
{
    use HasOptions;

    case Interne = 'interne';
    case Externe = 'externe';

    public function label(): string
    {
        return match ($this) {
            self::Interne => 'Cuisine interne',
            self::Externe => 'Cuisine externe',
        };
    }
}
