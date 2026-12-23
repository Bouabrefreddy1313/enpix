<?php

namespace App\Services\Seo;

use Illuminate\Support\Str;

/**
 * Balises SEO d'une page, rendues par <x-seo.meta> et <x-seo.schema> dans le <head>.
 * Construit par App\Services\Seo\SeoService (jamais de balises écrites à la main dans les vues).
 */
final class SeoData
{
    /** Longueurs maximales recommandées (Google). */
    public const TITLE_MAX = 60;

    public const DESCRIPTION_MAX = 155;

    /** @var list<array{name: string, url: string}> */
    public array $breadcrumbs = [];

    /** @var list<array<string, mixed>> objets schema.org (JSON-LD) */
    public array $schemas = [];

    public function __construct(
        public string $title,
        public ?string $description = null,
        public ?string $canonical = null,
        public bool $index = true,
        public ?string $image = null,
        public ?string $imageAlt = null,
        public string $type = 'website',
        public ?string $prev = null,
        public ?string $next = null,
        public ?int $imageWidth = null,
        public ?int $imageHeight = null,
    ) {}

    /** Titre final : coupé proprement à 60 caractères. */
    public function fullTitle(): string
    {
        return self::limit($this->title, self::TITLE_MAX);
    }

    public function metaDescription(): ?string
    {
        return $this->description ? self::limit(Str::squish($this->description), self::DESCRIPTION_MAX) : null;
    }

    public function robots(): string
    {
        return $this->index ? 'index, follow, max-image-preview:large' : 'noindex, follow';
    }

    public function noindex(): self
    {
        $this->index = false;

        return $this;
    }

    /** @param  list<array{name: string, url: string}>  $items */
    public function withBreadcrumbs(array $items): self
    {
        $this->breadcrumbs = $items;

        return $this;
    }

    /** @param  array<string, mixed>|null  $schema */
    public function addSchema(?array $schema): self
    {
        if ($schema) {
            $this->schemas[] = $schema;
        }

        return $this;
    }

    /** Coupe à la limite sur un mot entier, sans laisser de ponctuation pendante. */
    public static function limit(string $text, int $max): string
    {
        $text = Str::squish($text);

        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $cut = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space > $max * 0.6 ? mb_substr($cut, 0, $space) : $cut, " ,;:–-|·").'…';
    }
}
