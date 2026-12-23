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

    public const KEYS = ['home:featured', 'home:recent', 'home:communes', 'home:category-counts', 'home:savings'];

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

    /**
     * Vues des pages de location sur 30 jours (chemin => vues), d'après les statistiques de visite.
     *
     * @return array<string, int>
     */
    public static function landingViews(): array
    {
        return Cache::remember('seo:landing-views', 6 * 3600, function () {
            $counts = [];

            \App\Models\PageVisit::query()
                ->whereIn('route_name', ['location.landing', 'properties.index'])
                ->where('created_at', '>=', now()->subDays(30))
                ->select(['id', 'url'])
                ->orderByDesc('id')
                ->limit(20000)
                ->toBase()
                ->get()
                ->each(function ($row) use (&$counts) {
                    $path = strtolower(rtrim((string) parse_url($row->url, PHP_URL_PATH), '/'));
                    $counts[$path] = ($counts[$path] ?? 0) + 1;
                });

            arsort($counts);

            return $counts;
        });
    }

    /**
     * « Recherches populaires » de l'accueil : pages de location les plus vues (complétées par des
     * recherches types tant que les statistiques sont maigres).
     *
     * @return list<array{label: string, url: string}>
     */
    public static function popularSearches(int $limit = 10): array
    {
        $pages = [];

        foreach (self::landingViews() as $path => $views) {
            $segments = explode('/', trim($path, '/'));
            if (($segments[0] ?? null) !== 'location' || count($segments) < 2) {
                continue;
            }
            if ($page = \App\Services\Seo\LandingPage::resolve($segments[1], $segments[2] ?? null)) {
                $pages[$page->path()] = $page;
            }
            if (count($pages) >= $limit) {
                break;
            }
        }

        $defaults = [
            ['cocody', 'appartement', 3], ['yopougon', 'studio', null], ['cocody', 'studio', null], ['marcory', 'appartement', 2],
            ['yopougon', 'chambre_salon', null], ['koumassi', 'appartement', 2], ['cocody', 'villa', null], ['abobo', 'chambre_salon', null],
            ['plateau', 'appartement', 3], ['bingerville', 'maison_basse', null],
        ];

        foreach ($defaults as [$commune, $type, $rooms]) {
            if (count($pages) >= $limit) {
                break;
            }
            $page = new \App\Services\Seo\LandingPage($commune, PropertyType::from($type), $rooms);
            $pages[$page->path()] ??= $page;
        }

        return array_values(array_map(fn ($page) => [
            'label' => $page->subject().' '.$page->place(),
            'url' => $page->url(),
        ], $pages));
    }

    /**
     * « Déjà X FCFA économisés par nos locataires » : économie sur les frais d'agence des logements EnPix
     * effectivement LOUÉS (montant figé à la location), y compris ceux retirés depuis.
     */
    public static function totalSavings(): int
    {
        return (int) Cache::remember('home:savings', self::TTL_SECONDS, fn () => Property::withTrashed()
            ->where('offre_frais_reduits', true)->whereNotNull('rented_at')->sum('offre_economie'));
    }

    public static function flush(): void
    {
        foreach (self::KEYS as $key) {
            Cache::forget($key);
        }
    }
}
