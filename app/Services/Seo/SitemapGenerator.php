<?php

namespace App\Services\Seo;

use App\Models\Guide;
use App\Models\Property;
use App\Support\MediaUrl;
use Illuminate\Support\Facades\Cache;

/**
 * Sitemaps XML : un index + 4 sitemaps (annonces avec images, pages de location, guides, pages fixes).
 * Le XML est mis en cache (24 h) ; il est régénéré chaque nuit (seo:sitemap) et dès qu'une annonce
 * est publiée, louée ou retirée (forget()).
 *
 * Exclus : annonces non publiées ou louées, pages de location non indexables (moins de 3 annonces
 * et pas de texte rédigé), pages privées (admin, vendeur, messages, favoris, profil, connexion).
 */
final class SitemapGenerator
{
    public const SITEMAPS = ['annonces', 'pages-location', 'guides', 'pages'];

    private const TTL = 86400;

    public function index(): string
    {
        return Cache::remember('sitemap:index', self::TTL, function () {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

            foreach (self::SITEMAPS as $name) {
                $xml .= '  <sitemap><loc>'.e(route('sitemap.show', $name)).'</loc><lastmod>'.now()->toAtomString().'</lastmod></sitemap>'."\n";
            }

            return $xml.'</sitemapindex>'."\n";
        });
    }

    public function sitemap(string $name): string
    {
        return Cache::remember('sitemap:'.$name, self::TTL, fn () => match ($name) {
            'annonces' => $this->listings(),
            'pages-location' => $this->landings(),
            'guides' => $this->guides(),
            'pages' => $this->pages(),
        });
    }

    /** Vide le cache ; regenerate = reconstruit tout de suite (commande nocturne). */
    public static function forget(bool $regenerate = false): void
    {
        Cache::forget('sitemap:index');
        foreach (self::SITEMAPS as $name) {
            Cache::forget('sitemap:'.$name);
        }

        if ($regenerate) {
            $generator = new self;
            $generator->index();
            foreach (self::SITEMAPS as $name) {
                $generator->sitemap($name);
            }
        }
    }

    /** Nombre d'URL par sitemap (pour la commande et l'admin). */
    public function counts(): array
    {
        return collect(self::SITEMAPS)->mapWithKeys(fn ($name) => [$name => substr_count($this->sitemap($name), '<url>')])->all();
    }

    private function listings(): string
    {
        $xml = $this->open(images: true);

        Property::query()->published()
            ->with(['media' => fn ($q) => $q->whereIn('collection_name', ['cover', 'images'])->orderBy('order_column')])
            ->select(['id', 'reference', 'slug', 'type', 'rooms', 'commune', 'quartier', 'title', 'updated_at', 'published_at', 'status', 'user_id'])
            ->orderByDesc('published_at')
            ->chunk(200, function ($properties) use (&$xml) {
                foreach ($properties as $property) {
                    $images = '';
                    foreach ($property->media->take(10) as $i => $media) {
                        $caption = $media->getCustomProperty('alt') ?: $property->title.' – photo '.($i + 1);
                        $images .= '<image:image><image:loc>'.e(url(MediaUrl::available($media, ['large']))).'</image:loc><image:title>'.e($caption).'</image:title></image:image>';
                    }

                    $xml .= $this->url($property->url(), $property->updated_at?->toAtomString(), $images);
                }
            });

        return $xml.'</urlset>'."\n";
    }

    private function landings(): string
    {
        $xml = $this->open();

        foreach (LandingPage::all() as $page) {
            $content = new LandingContent($page);

            if ($content->indexable() && ($page->isRoot() || $content->stats()['count'] > 0 || $content->custom()?->hasWrittenContent())) {
                $xml .= $this->url($page->url(), $content->custom()?->updated_at?->toAtomString());
            }
        }

        return $xml.'</urlset>'."\n";
    }

    private function guides(): string
    {
        $xml = $this->open();
        $xml .= $this->url(route('guides.index'));

        Guide::query()->published()->orderByDesc('published_at')->get(['slug', 'updated_at'])
            ->each(function (Guide $guide) use (&$xml) {
                $xml .= $this->url($guide->url(), $guide->updated_at?->toAtomString());
            });

        return $xml.'</urlset>'."\n";
    }

    private function pages(): string
    {
        $xml = $this->open();

        foreach (['/', '/nos-avantages', '/contact', '/a-propos', '/conditions', '/confidentialite'] as $path) {
            $xml .= $this->url(url($path));
        }

        return $xml.'</urlset>'."\n";
    }

    private function open(bool $images = false): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'
            .($images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '').'>'."\n";
    }

    private function url(string $loc, ?string $lastmod = null, string $extra = ''): string
    {
        return '  <url><loc>'.e($loc).'</loc>'.($lastmod ? '<lastmod>'.$lastmod.'</lastmod>' : '').$extra.'</url>'."\n";
    }
}
