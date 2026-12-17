<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum MessageType: string
{
    use HasOptions;

    case Texte = 'texte';
    case Image = 'image';
    case Fichier = 'fichier';

    public function label(): string
    {
        return match ($this) {
            self::Texte => 'Texte',
            self::Image => 'Image',
            self::Fichier => 'Fichier',
        };
    }
}
