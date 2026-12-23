<?php

namespace App\Http\Middleware;

use App\Models\Property;
use App\Services\Seo\ListingAvailability;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * URL d'annonce (/annonce/{slug}-{référence}) : 301 vers l'adresse canonique si le slug a changé,
 * puis règles de disponibilité (voir ListingAvailability) : affichage, 301 ou 410.
 */
class EnsureListingAvailable
{
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');

        if (! $property instanceof Property) {
            abort(410);
        }

        [$decision, $target] = ListingAvailability::decide($property, $request->user());

        if ($decision === ListingAvailability::GONE) {
            abort(410);
        }

        if ($decision === ListingAvailability::REDIRECT) {
            return redirect()->to($target, 301);
        }

        // Ancien slug (le type, les pièces ou le quartier ont changé) : adresse canonique
        if ($request->route()->originalParameter('property') !== $property->getRouteKey()) {
            $query = $request->getQueryString();

            return redirect()->to($property->url().($query ? '?'.$query : ''), 301);
        }

        return $next($request);
    }
}
