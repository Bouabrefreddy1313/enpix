<?php

namespace App\Support;

use App\Enums\PropertyType;
use App\Models\Property;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Blocs de la page d'accueil mis en cache 10 minutes.
 * Vidé automatiquement par App\Observers\PropertyObserver (annonce créée, modifiée, supprimée,
 * photo ajoutée ou miniature générée).
 */
final class HomeCache
{
    public const TTL_SECONDS = 600;

    public const KEYS = ['home:featured', 'home:recent', 'home:communes', 'home:category-counts'];

    /** "À la une" : 8 annonces mises en avant (avec leurs photos pour les cartes). */
    public static function featured(): Collection
    {
        return Cache::remember('home:featured', self::TTL_SECONDS, fn () => Property::query()
            ->published()->featured()->forCards()
            ->latest('published_at')->take(8)->get());
    }

    /** "Annonces récentes" : 8 dernières annonces publiées. */
    public static function recent(): Collection
    {
        return Cache::remember('home:recent', self::TTL_SECONDS, fn () => Property::query()
            ->published()->forCards()
            ->latest('published_at')->latest('id')->take(8)->get());
    }

    /** "Par commune" : 8 communes avec le plus d'annonces. */
    public static function communes(): Collection
    {
        $rows = Cache::remember('home:communes', self::TTL_SECONDS, fn () => Property::query()->published()
            ->select('commune')->selectRaw('count(*) as total')
            ->groupBy('commune')->orderByDesc('total')->orderBy('commune')
            ->take(8)->toBase()->get()
            ->map(fn ($r) => ['commune' => $r->commune, 'total' => (int) $r->total])
            ->all());

        return collect($rows)->map(fn (array $r) => (object) $r);
    }

    /** @return array<string, int> type => nombre d'annonces publiées */
    public static function categoryCounts(): array
    {
        return Cache::remember('home:category-counts', self::TTL_SECONDS, fn () => Property::query()->published()
            ->select('type')->selectRaw('count(*) as total')
            ->groupBy('type')->get()
            ->mapWithKeys(fn ($row) => [($row->type instanceof PropertyType ? $row->type->value : $row->type) => (int) $row->total])
            ->all());
    }

    public static function flush(): void
    {
        foreach (self::KEYS as $key) {
            Cache::forget($key);
        }
    }
}
