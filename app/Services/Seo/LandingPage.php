<?php

namespace App\Services\Seo;

use App\Enums\PropertyType;
use App\Models\Property;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Page de location générée (SEO) à partir de l'URL :
 *   /location                                      toutes les annonces
 *   /location/{commune}                            /location/cocody
 *   /location/{type}                               /location/appartement
 *   /location/{commune}/{quartier}                 /location/cocody/riviera-palmeraie
 *   /location/{commune}/{type}                     /location/yopougon/studio
 *   /location/{commune}/{type}-{n}-pieces          /location/cocody/appartement-3-pieces
 * Les slugs viennent de config/location.php (communes) et de PropertyType::slug().
 */
final class LandingPage
{
    public function __construct(
        public readonly ?string $communeSlug = null,
        public readonly ?PropertyType $type = null,
        public readonly ?int $rooms = null,
        public readonly ?string $quartier = null,
        public readonly ?string $quartierSlug = null,
    ) {}

    /* ======================== Résolution ======================== */

    /** null = URL inconnue (404). */
    public static function resolve(?string $first = null, ?string $second = null): ?self
    {
        if ($first === null) {
            return new self;
        }

        $communes = config('location.communes');

        // /location/{type} ou /location/{type}-{n}-pieces
        if (! isset($communes[$first])) {
            if ($second !== null) {
                return null;
            }

            [$type, $rooms] = self::parseType($first);

            return $type ? new self(null, $type, $rooms) : null;
        }

        if ($second === null) {
            return new self($first);
        }

        [$type, $rooms] = self::parseType($second);

        if ($type) {
            return new self($first, $type, $rooms);
        }

        $quartier = self::quartiersOf($first)[$second] ?? null;

        return $quartier ? new self($first, null, null, $quartier, $second) : null;
    }

    /** "appartement-3-pieces" → [Appartement, 3] ; "studio" → [Studio, null]. */
    private static function parseType(string $slug): array
    {
        if (preg_match('/^([a-z-]+)-(\d{1,2})-pieces$/', $slug, $m)) {
            $type = PropertyType::fromSlug($m[1]);

            return $type && $type->hasRoomVariants() && (int) $m[2] >= 1 && (int) $m[2] <= 9 ? [$type, (int) $m[2]] : [null, null];
        }

        return [PropertyType::fromSlug($slug), null];
    }

    /**
     * Quartiers connus d'une commune (annonces en ligne ou louées) : slug => nom.
     *
     * @return array<string, string>
     */
    public static function quartiersOf(string $communeSlug): array
    {
        $name = config('location.communes')[$communeSlug] ?? null;

        if (! $name) {
            return [];
        }

        return Cache::remember('location:quartiers:'.$communeSlug, 3600, fn () => Property::query()
            ->whereIn('status', ['publie', 'loue'])
            ->where('commune', $name)
            ->whereNotNull('quartier')
            ->distinct()
            ->orderBy('quartier')
            ->pluck('quartier')
            ->mapWithKeys(fn (string $q) => [Str::slug($q) => $q])
            ->filter(fn ($q, $slug) => $slug !== '')
            ->all());
    }

    public static function forget(): void
    {
        foreach (array_keys(config('location.communes')) as $slug) {
            Cache::forget('location:quartiers:'.$slug);
        }
    }

    /** Page commune / type d'une annonce (cible des redirections d'annonces louées ou retirées). */
    public static function forProperty(Property $property, bool $withRooms = true): self
    {
        $communeSlug = self::communeSlug($property->commune);
        $type = $property->type?->isRentable() ? $property->type : null;

        return new self($communeSlug, $type, $withRooms && $type?->hasRoomVariants() ? $property->rooms : null);
    }

    public static function communeSlug(?string $name): ?string
    {
        return $name ? (array_search($name, config('location.communes'), true) ?: null) : null;
    }

    /* ======================== Informations ======================== */

    public function communeName(): ?string
    {
        return $this->communeSlug ? config('location.communes')[$this->communeSlug] ?? null : null;
    }

    public function isRoot(): bool
    {
        return ! $this->communeSlug && ! $this->type && ! $this->quartier;
    }

    /** Chemin canonique : /location/cocody/appartement-3-pieces */
    public function path(): string
    {
        $segments = ['location'];

        if ($this->communeSlug) {
            $segments[] = $this->communeSlug;
        }

        if ($this->quartierSlug) {
            $segments[] = $this->quartierSlug;
        } elseif ($this->type) {
            $segments[] = $this->type->slug().($this->rooms ? '-'.$this->rooms.'-pieces' : '');
        }

        return '/'.implode('/', $segments);
    }

    public function url(): string
    {
        return url($this->path());
    }

    /** Filtres équivalents pour Property::filter(). */
    public function filters(): array
    {
        return array_filter([
            'commune' => $this->communeName(),
            'quartier' => $this->quartier,
            'type' => $this->type?->value,
            'rooms' => $this->rooms,
        ]);
    }

    /** « Appartements 3 pièces », « Studios », « Logements » */
    public function subject(): string
    {
        if (! $this->type) {
            return 'Logements';
        }

        return $this->type->plural().($this->rooms ? ' '.$this->rooms.' pièces' : '');
    }

    /** « à Cocody », « à Riviera Palmeraie (Cocody) », « à Abidjan » */
    public function place(): string
    {
        return match (true) {
            (bool) $this->quartier => 'à '.$this->quartier.' ('.$this->communeName().')',
            (bool) $this->communeSlug => 'à '.$this->communeName(),
            default => 'à Abidjan',
        };
    }

    /** H1 unique : « Appartements 3 pièces à louer à Cocody » */
    public function h1(): string
    {
        return $this->subject().' à louer '.$this->place();
    }

    /**
     * Fil d'Ariane : Accueil > Location > Cocody > Appartement 3 pièces.
     *
     * @return list<array{name: string, url: string}>
     */
    public function breadcrumbs(): array
    {
        $items = [
            ['name' => 'Accueil', 'url' => url('/')],
            ['name' => 'Location', 'url' => url('/location')],
        ];

        if ($this->communeSlug) {
            $items[] = ['name' => $this->communeName(), 'url' => (new self($this->communeSlug))->url()];
        } elseif ($this->type) {
            $items[] = ['name' => $this->type->plural(), 'url' => (new self(null, $this->type))->url()];
        }

        if ($this->communeSlug && $this->quartier) {
            $items[] = ['name' => $this->quartier, 'url' => $this->url()];
        } elseif ($this->communeSlug && $this->type) {
            if ($this->rooms) {
                $items[] = ['name' => $this->type->plural(), 'url' => (new self($this->communeSlug, $this->type))->url()];
            }
            $items[] = ['name' => $this->type->label().($this->rooms ? ' '.$this->rooms.' pièces' : ''), 'url' => $this->url()];
        } elseif (! $this->communeSlug && $this->type && $this->rooms) {
            $items[] = ['name' => $this->type->label().' '.$this->rooms.' pièces', 'url' => $this->url()];
        }

        return $items;
    }

    /** Toutes les pages de location (communes, types, commune × type, commune × type × pièces, quartiers). */
    public static function all(): iterable
    {
        yield new self;

        foreach (PropertyType::rentable() as $type) {
            yield new self(null, $type);
        }

        foreach (array_keys(config('location.communes')) as $commune) {
            yield new self($commune);

            foreach (PropertyType::rentable() as $type) {
                yield new self($commune, $type);

                if ($type->hasRoomVariants()) {
                    foreach (range(2, 5) as $rooms) {
                        yield new self($commune, $type, $rooms);
                    }
                }
            }

            foreach (self::quartiersOf($commune) as $slug => $name) {
                yield new self($commune, null, null, $name, $slug);
            }
        }
    }
}
