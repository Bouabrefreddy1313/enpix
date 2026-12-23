<?php

namespace App\Services\Seo;

use App\Enums\PropertyStatus;
use App\Models\Guide;
use App\Models\Property;
use App\Support\MediaUrl;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Construit les balises SEO de chaque type de page (titre ≤ 60, description ≤ 155, canonical absolu
 * en minuscules, robots, Open Graph / Twitter, fil d'Ariane, données structurées).
 */
final class SeoService
{
    /** Zones privées : "noindex" + exclues du sitemap (+ en-tête X-Robots-Tag, voir SeoHeaders). */
    public const PRIVATE_PREFIXES = [
        '/admin', '/vendeur', '/messages', '/favoris', '/profil', '/login', '/register', '/password', '/forgot-password',
        '/reset-password', '/verify-email', '/confirm-password', '/settings', '/notifications', '/devenir-vendeur', '/dashboard',
        '/offline', '/livewire', '/push', '/videos', '/decouvrir',
    ];

    public function __construct(private SchemaBuilder $schema) {}

    public static function isPrivatePath(string $path): bool
    {
        $path = '/'.ltrim(Str::lower($path), '/');

        foreach (self::PRIVATE_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    /** Ajoute « | EnPix » si la place le permet (titre total ≤ 60). */
    public static function brand(string $title): string
    {
        $suffix = ' | '.Settings::get('seo.site_name');

        return mb_strlen($title.$suffix) <= SeoData::TITLE_MAX ? $title.$suffix : $title;
    }

    /** Canonical absolu, en minuscules, sans paramètres (sauf la page > 1). */
    public static function canonical(?string $path = null, int $page = 1): string
    {
        $path = Str::lower('/'.ltrim($path ?? request()->path(), '/'));
        $url = rtrim(url($path), '/') ?: url('/');

        return $page > 1 ? $url.'?page='.$page : ($path === '/' ? url('/') : $url);
    }

    /** Balises par défaut d'une page (titre de la page, sinon titre du site). */
    public function defaults(?string $title = null, ?Request $request = null): SeoData
    {
        $request ??= request();
        $path = '/'.ltrim($request->path(), '/');

        $seo = new SeoData(
            title: $title ? self::brand($title) : Settings::get('seo.site_name').' – '.Settings::get('seo.default_title'),
            description: Settings::get('seo.default_description'),
            canonical: self::canonical($path),
            image: url(Settings::get('seo.og_image')),
        );

        // Zones privées et recherche interne avec paramètres : jamais indexées
        if (self::isPrivatePath($path) || $request->query('q')) {
            $seo->noindex();
        }

        return $seo;
    }

    /** Accueil : Organization + WebSite (SearchAction). */
    public function home(): SeoData
    {
        $seo = new SeoData(
            title: Settings::get('seo.site_name').' – '.Settings::get('seo.default_title'),
            description: Settings::get('seo.default_description'),
            canonical: url('/'),
            image: url(Settings::get('seo.og_image')),
        );

        return $seo->addSchema($this->schema->organization())->addSchema($this->schema->website());
    }

    /* ======================== Annonce ======================== */

    /** « Appartement 3 pièces à louer Cocody Angré – 250 000 FCFA | EnPix » */
    public function propertyTitle(Property $p): string
    {
        if ($p->seo_title) {
            return $p->seo_title;
        }

        $kind = trim($p->type->label().' '.($p->roomsLabel() ?? ''));
        $price = number_format((int) ($p->isShortStay() ? $p->nightly_price : $p->price), 0, ',', ' ').' FCFA'.($p->isShortStay() ? '/nuit' : '');
        $place = trim($p->commune.' '.$p->quartier);

        foreach ([
            "{$kind} à louer {$place} – {$price}",
            "{$kind} à louer {$p->commune} – {$price}",
            "{$kind} à louer {$place}",
        ] as $candidate) {
            if (mb_strlen(self::brand($candidate)) <= SeoData::TITLE_MAX && str_contains(self::brand($candidate), '|')) {
                return self::brand($candidate);
            }
        }

        return SeoData::limit("{$kind} à louer {$p->commune} – {$price}", SeoData::TITLE_MAX);
    }

    /** Loyer, coût d'entrée, points forts et disponibilité. */
    public function propertyDescription(Property $p): string
    {
        if ($p->seo_description) {
            return $p->seo_description;
        }

        $strengths = array_filter([
            $p->furnished ? 'meublé' : null,
            in_array($p->electricity_meter?->value, ['individuel', 'prepaye'], true) ? 'compteur individuel' : null,
            $p->parking ? 'parking' : null,
            in_array('gardien', $p->security ?? [], true) ? 'gardien' : null,
            $p->internal_toilets ? 'toilettes internes' : null,
            $p->surface_m2 ? $p->surface_m2.' m²' : null,
        ]);

        $parts = [
            trim($p->type->label().' '.($p->roomsLabel() ?? '')).' à louer à '.$p->location.' : '.html_entity_decode($p->formatted_price),
            $p->entry_cost ? 'pour entrer '.number_format($p->entry_cost, 0, ',', ' ').' FCFA' : null,
            $strengths ? implode(', ', array_slice($strengths, 0, 3)) : null,
            mb_strtolower($p->availabilityLabel()),
        ];

        return SeoData::limit(implode('. ', array_map(fn (string $s) => mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1), array_filter($parts))).'.', SeoData::DESCRIPTION_MAX);
    }

    /** @return list<array{name: string, url: string}> Accueil > Location > Cocody > Appartement 3 pièces > Annonce */
    public function propertyBreadcrumbs(Property $p): array
    {
        $landing = LandingPage::forProperty($p);
        $items = $landing->breadcrumbs();
        $items[] = ['name' => Str::limit($p->title, 60), 'url' => $p->url()];

        return $items;
    }

    public function property(Property $p): SeoData
    {
        $media = $p->getMedia('cover')->merge($p->getMedia('images'));
        $cover = $media->first();
        $images = $media->take(8)->map(fn ($m) => MediaUrl::available($m, ['large', 'card']))->filter()->values()->all();

        $seo = new SeoData(
            title: $this->propertyTitle($p),
            description: $this->propertyDescription($p),
            canonical: $p->url(),
            index: $p->status === PropertyStatus::Publie && $p->isPubliclyVisible(),
            // Image de partage 1080 × 1080 (photo, loyer, quartier, avantage EnPix) : WhatsApp, Facebook
            image: $cover ? \App\Services\ShareImageService::url($p) : url(Settings::get('seo.og_image')),
            imageAlt: $p->title,
            imageWidth: $cover ? \App\Services\ShareImageService::SIZE : null,
            imageHeight: $cover ? \App\Services\ShareImageService::SIZE : null,
        );

        $seo->withBreadcrumbs($this->propertyBreadcrumbs($p))
            ->addSchema($this->schema->listing($p, $images, $p->description))
            ->addSchema($this->schema->breadcrumbs($seo->breadcrumbs));

        foreach ($p->getMedia('videos')->take(1) as $video) {
            $seo->addSchema($this->schema->video($video, $p));
        }

        // Louée : visible 60 jours (bandeau + similaires) mais plus proposée aux moteurs
        if ($p->status === PropertyStatus::Loue) {
            $seo->noindex();
        }

        return $seo;
    }

    /* ======================== Page de location ======================== */

    public function landing(LandingPage $page, LandingContent $content, int $pageNumber = 1, bool $hasFilters = false): SeoData
    {
        $suffix = $pageNumber > 1 ? ' – Page '.$pageNumber : '';

        $seo = new SeoData(
            title: self::brand(SeoData::limit($content->title(), SeoData::TITLE_MAX - mb_strlen($suffix) - 9).$suffix),
            description: SeoData::limit($content->metaDescription(), SeoData::DESCRIPTION_MAX - mb_strlen($suffix)).$suffix,
            canonical: self::canonical($page->path(), $pageNumber),
            index: $content->indexable(),
            image: url(Settings::get('seo.og_image')),
        );

        // Filtres en paramètres (?budget…) : canonical vers la page propre ; recherche libre (?q) : noindex
        if ($hasFilters) {
            $seo->canonical = self::canonical($page->path());
        }

        if (request()->query('q')) {
            $seo->noindex();
        }

        $seo->withBreadcrumbs($page->breadcrumbs())
            ->addSchema($this->schema->breadcrumbs($seo->breadcrumbs))
            ->addSchema($pageNumber === 1 ? $this->schema->faq($content->faq()) : null);

        return $seo;
    }

    /* ======================== Guides et pages ======================== */

    public function guide(Guide $guide): SeoData
    {
        $seo = new SeoData(
            title: self::brand(SeoData::limit($guide->seo_title ?: $guide->title, SeoData::TITLE_MAX - 9)),
            description: $guide->metaDescription(),
            canonical: $guide->url(),
            index: $guide->isPublished(),
            image: $guide->coverUrl() ?? url(Settings::get('seo.og_image')),
            imageAlt: $guide->title,
            type: 'article',
        );

        $seo->withBreadcrumbs([
            ['name' => 'Accueil', 'url' => url('/')],
            ['name' => 'Guides', 'url' => route('guides.index')],
            ['name' => Str::limit($guide->title, 60), 'url' => $guide->url()],
        ]);

        return $seo->addSchema($this->schema->article($guide))
            ->addSchema($this->schema->breadcrumbs($seo->breadcrumbs))
            ->addSchema($this->schema->faq((array) $guide->faq));
    }

    /**
     * Page statique (contact, à propos, guides…).
     *
     * @param  list<array{name: string, url: string}>  $breadcrumbs
     */
    public function page(string $title, string $description, string $path, array $breadcrumbs = []): SeoData
    {
        $seo = new SeoData(
            title: self::brand($title),
            description: $description,
            canonical: self::canonical($path),
            image: url(Settings::get('seo.og_image')),
        );

        $breadcrumbs = $breadcrumbs ?: [['name' => 'Accueil', 'url' => url('/')], ['name' => $title, 'url' => self::canonical($path)]];

        return $seo->withBreadcrumbs($breadcrumbs)->addSchema($this->schema->breadcrumbs($breadcrumbs));
    }
}
