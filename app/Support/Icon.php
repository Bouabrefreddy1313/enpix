<?php

namespace App\Support;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;

/**
 * Icônes Heroicons (via Flux) mises en cache.
 *
 * Un composant <flux:icon> coûte ~13 ms à rendre sans OPcache (~0,6 ms avec) : avec des dizaines
 * d'icônes par page (cartes, barre d'onglets…), c'était la première cause de lenteur serveur.
 * Ici chaque icône (nom + variante) n'est rendue qu'UNE fois par Flux, puis gardée :
 *   - en mémoire pour la requête en cours ;
 *   - sur disque (storage/framework/cache/icons) pour les requêtes suivantes.
 *
 * Utilisation dans les vues : @icon('map-pin', 'mini', 'size-4 text-primary')
 *                             @icon($feature->icon(), 'outline', 'size-5', 'x-show="open"')
 */
final class Icon
{
    private const PLACEHOLDER = '__ENPIX_ICON_CLASS__';

    /** @var array<string, string> */
    private static array $memory = [];

    public static function svg(string $name, ?string $variant = 'outline', string $class = '', string $attributes = ''): HtmlString
    {
        $variant = $variant ?: 'outline';
        $template = self::$memory["{$variant}/{$name}"] ??= self::load($name, $variant);

        $svg = str_replace(self::PLACEHOLDER, e($class), $template);

        if ($attributes !== '') {
            $svg = preg_replace('/^<svg\b/', '<svg '.$attributes, $svg, 1);
        }

        return new HtmlString($svg);
    }

    private static function load(string $name, string $variant): string
    {
        $file = storage_path("framework/cache/icons/{$variant}/{$name}.svg");

        if (is_file($file)) {
            return (string) file_get_contents($file);
        }

        // Premier rendu (lent) par Flux, puis mise en cache
        $svg = trim(Blade::render(
            '<flux:icon :icon="$name" :variant="$variant" class="'.self::PLACEHOLDER.'" />',
            ['name' => $name, 'variant' => $variant],
        ));

        File::ensureDirectoryExists(dirname($file));
        File::put($file, $svg);

        return $svg;
    }
}
