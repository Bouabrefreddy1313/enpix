<?php

namespace App\Http\Controllers;

use App\Services\Seo\SeoService;
use Illuminate\Http\Response;

/**
 * robots.txt dynamique : hors production tout est bloqué (préproduction jamais indexée) ;
 * en production, espaces privés et recherches internes à paramètres exclus, sitemap déclaré.
 */
class RobotsController extends Controller
{
    public function __invoke(): Response
    {
        if (! app()->isProduction()) {
            $lines = ['User-agent: *', 'Disallow: /'];
        } else {
            $lines = ['User-agent: *', 'Allow: /'];

            // /livewire reste accessible : ses scripts servent au rendu de la page par Google
            foreach (array_diff(SeoService::PRIVATE_PREFIXES, ['/livewire']) as $prefix) {
                $lines[] = 'Disallow: '.$prefix;
            }

            $lines = array_merge($lines, [
                'Disallow: /*?q=',
                'Disallow: /*&q=',
                '',
                'Sitemap: '.route('sitemap'),
            ]);
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
