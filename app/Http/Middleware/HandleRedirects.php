<?php

namespace App\Http\Middleware;

use App\Models\Redirect;
use App\Services\Seo\SeoService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * URL canoniques et anciennes adresses (avant le contrôleur, pages GET uniquement) :
 *  1. URL en minuscules (301) ;
 *  2. table "redirects" (301 / 302 / 410), gérée dans Admin → SEO → Redirections ;
 *  3. anciennes URL de vente / achat (…/vente, /acheter, ?transaction=vente) → /location (301) ;
 *  4. zones privées : en-tête X-Robots-Tag "noindex, nofollow".
 * HTTPS, sans www et sans slash final sont gérés par le .htaccess.
 */
class HandleRedirects
{
    /** Chemins jamais redirigés (fichiers, Livewire, API internes). */
    private const IGNORED = ['livewire', 'storage', 'build', 'icons', 'splash', 'fonts', 'images', 'videos', 'broadcasting', 'up'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $next($request);
        }

        $path = '/'.ltrim($request->path(), '/');
        $first = Str::before(ltrim($path, '/'), '/');

        if (in_array($first, self::IGNORED, true) || str_contains($first, '.')) {
            return $next($request);
        }

        $query = $request->getQueryString();

        // 1. Minuscules
        if ($path !== Str::lower($path)) {
            return redirect()->to(Str::lower($path).($query ? '?'.$query : ''), 301);
        }

        // 2. Table des redirections
        if ($rule = Redirect::map()[Redirect::normalize($path)] ?? null) {
            Redirect::query()->where('from_path', Redirect::normalize($path))->update(['hits' => DB::raw('hits + 1'), 'last_hit_at' => now()]);

            if ($rule['code'] === 410) {
                abort(410);
            }

            // Ancienne adresse d'une annonce louée depuis longtemps, archivée ou supprimée : destination finale
            // directement (pas de chaîne de redirections), ou 410 si elle n'a jamais été publiée
            if (str_starts_with($rule['to'], '/annonce/')) {
                $property = (new \App\Models\Property)->resolveSoftDeletableRouteBinding(substr($rule['to'], 9));
                if ($property) {
                    [$decision, $final] = \App\Services\Seo\ListingAvailability::decide($property);
                    if ($decision === \App\Services\Seo\ListingAvailability::GONE) {
                        abort(410);
                    }
                    if ($decision === \App\Services\Seo\ListingAvailability::REDIRECT) {
                        return redirect()->to($final, 301);
                    }
                }
            }

            return redirect()->to($this->target($rule['to'], $request), $rule['code']);
        }

        // 3. Anciennes URL de vente / achat : la page de location équivalente
        // (/annonces?…&transaction=vente : LegacyListingController garde la commune et le type)
        if (preg_match('#(^|/)(vente|ventes|achat|achats|acheter|a-vendre)(/|$)#', $path)
            || ($request->query('transaction') === 'vente' && $path !== '/annonces')) {
            return redirect()->to($this->rentalEquivalent($path), 301);
        }

        $response = $next($request);

        // 4. Zones privées : jamais indexées, même si une page oublie la balise meta
        if (SeoService::isPrivatePath($path)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    /** /vente/villa/cocody → /location/cocody/villa (commune et type conservés quand on les reconnaît). */
    private function rentalEquivalent(string $path): string
    {
        $segments = array_values(array_diff(explode('/', trim($path, '/')),
            ['vente', 'ventes', 'achat', 'achats', 'acheter', 'a-vendre', 'location', 'annonces', 'immobilier']));

        $communes = config('location.communes');
        $commune = collect($segments)->first(fn ($s) => isset($communes[$s]));
        $type = collect($segments)->map(fn ($s) => \App\Enums\PropertyType::fromSlug($s === 'maison' ? 'maison-basse' : $s))
            ->first(fn ($t) => $t?->isRentable());

        return (new \App\Services\Seo\LandingPage($commune, $type))->url();
    }

    /** Cible absolue ; conserve les paramètres utiles (filtres) sauf "transaction". */
    private function target(string $to, Request $request): string
    {
        $url = Str::startsWith($to, ['http://', 'https://']) ? $to : url($to);
        $params = collect($request->query())->except(['transaction'])->all();

        return $params && ! str_contains($url, '?') ? $url.'?'.http_build_query($params) : $url;
    }
}
