<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ConversationStatus: string
{
    use HasOptions;

    case Ouverte = 'ouverte';
    case Fermee = 'fermee';

    public function label(): string
    {
        return match ($this) {
            self::Ouverte => 'Ouverte',
            self::Fermee => 'Fermée',
        };
    }
}
