<?php

namespace App\Http\Controllers;

use App\Enums\PropertyType;
use App\Models\Property;
use App\Services\Seo\LandingPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Anciennes adresses (avant le recentrage sur la location) : toujours une 301, jamais de 404.
 *   /annonces?type=villa&commune=Cocody&transaction=vente  → /location/cocody/villa
 *   /annonces/{ancien-slug}                                  → /annonce/{slug}-{référence}
 * (les slugs connus ont aussi une entrée dans la table redirects, traitée avant ce contrôleur)
 */
class LegacyListingController extends Controller
{
    private const LEGACY_TYPES = ['maison' => 'maison_basse'];

    public function index(Request $request): RedirectResponse
    {
        $type = $request->query('type');
        $type = is_string($type) ? PropertyType::tryFrom(self::LEGACY_TYPES[$type] ?? $type) : null;
        $type = $type?->isRentable() ? $type : null;

        $commune = $request->query('commune');
        $communeSlug = is_string($commune) ? LandingPage::communeSlug(config('location.commune_aliases')[$commune] ?? $commune) : null;
        $communeSlug ??= is_string($commune) && isset(config('location.communes')[Str::slug($commune)]) ? Str::slug($commune) : null;

        $query = array_filter([
            'q' => is_string($request->query('q')) ? $request->query('q') : null,
            'max_price' => is_numeric($request->query('max_price')) ? (int) $request->query('max_price') : null,
        ]);

        $url = (new LandingPage($communeSlug, $type))->url();

        return redirect()->to($url.($query ? '?'.http_build_query($query) : ''), 301);
    }

    public function show(string $slug): RedirectResponse
    {
        $property = Property::withTrashed()->where('slug', Str::lower($slug))->first();

        return redirect()->to($property ? $property->url() : url('/location'), 301);
    }
}
