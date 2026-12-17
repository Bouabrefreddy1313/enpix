<?php

namespace App\Enums\Concerns;

/**
 * Helpers communs aux enums "backed" munis d'une méthode label().
 */
trait HasOptions
{
    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return array<string, string> [valeur => libellé] — pratique pour les <select>. */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label()])
            ->all();
    }
}
