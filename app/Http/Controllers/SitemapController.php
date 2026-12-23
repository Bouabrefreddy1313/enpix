<?php

namespace App\Http\Controllers;

use App\Services\Seo\SitemapGenerator;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function index(SitemapGenerator $sitemaps): Response
    {
        return $this->xml($sitemaps->index());
    }

    public function show(SitemapGenerator $sitemaps, string $name): Response
    {
        return $this->xml($sitemaps->sitemap($name));
    }

    /** Fichier de vérification IndexNow (https://site/{clé}.txt). */
    public function indexNowKey(string $key): Response
    {
        $expected = (string) config('location.indexnow_key');

        abort_unless($expected !== '' && hash_equals($expected, $key), 404);

        return response($expected, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function xml(string $xml): Response
    {
        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'X-Robots-Tag' => 'noindex, follow',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
