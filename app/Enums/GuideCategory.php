<?php

namespace App\Enums;

enum GuideCategory: string
{
    case Quartiers = 'quartiers';
    case Conseils = 'conseils';
    case Demarches = 'demarches';

    public function label(): string
    {
        return match ($this) {
            self::Quartiers => 'Quartiers',
            self::Conseils => 'Conseils locataires',
            self::Demarches => 'Démarches',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
