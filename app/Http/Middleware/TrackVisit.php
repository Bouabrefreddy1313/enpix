<?php

namespace App\Http\Middleware;

use App\Enums\TrafficSource;
use App\Jobs\RecordPageVisit;
use App\Models\PageVisit;
use App\Models\Property;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Jenssegers\Agent\Agent;
use Symfony\Component\HttpFoundation\Response;

/**
 * Statistiques de visite des pages publiques.
 *
 * Enregistre (après l'envoi de la réponse, sans bloquer la page) chaque page vue réussie et le compteur
 * de vues des annonces, sauf :
 * requêtes non-GET, appels Livewire internes, préchargements, robots, admin.
 * La source (facebook, whatsapp, google, instagram, direct…) est déterminée à l'arrivée
 * sur le site (referrer externe ou utm_source) puis conservée pour la session.
 */
class TrackVisit
{
    public const SESSION_SOURCE = 'visit.source';

    public const SESSION_PWA = 'visit.pwa';

    /** Cookie posé par le JS quand l'application est ouverte en mode installé (display-mode: standalone). */
    public const PWA_COOKIE = 'immo_pwa';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Préparé pendant la requête (session encore ouverte), enregistré dans terminate()
        if ($this->shouldTrack($request, $response)) {
            $request->attributes->set('track.visit', $this->payload($request));
        }

        return $response;
    }

    /**
     * Appelé par Laravel APRÈS l'envoi de la réponse au navigateur (fastcgi_finish_request avec PHP-FPM) :
     * la page n'attend jamais ces écritures. Une seule exécution par requête.
     */
    public function terminate(Request $request, Response $response): void
    {
        if ($payload = $request->attributes->get('track.visit')) {
            rescue(fn () => (new RecordPageVisit($payload))->handle(), report: true);

            // Compteur de vues de l'annonce (une fois par visiteur et par jour)
            $property = $request->route('property');
            if ($property instanceof Property) {
                rescue(fn () => app(\App\Services\PropertyViewCounter::class)->record($property, $request), report: true);
            }
        }
    }

    private function shouldTrack(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return false;
        }

        // Appels internes Livewire / préchargements du navigateur
        if ($request->hasHeader('X-Livewire') || $request->is('livewire/*', 'livewire-*/*')
            || in_array(strtolower((string) ($request->header('Sec-Purpose') ?? $request->header('Purpose'))), ['prefetch', 'prerender'], true)) {
            return false;
        }

        if ($request->user()?->isAdmin()) {
            return false;
        }

        $userAgent = (string) $request->userAgent();
        if ($userAgent === '') {
            return false;
        }

        $agent = new Agent;
        $agent->setUserAgent($userAgent);

        return ! $agent->isRobot();
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $property = $request->route('property');

        return [
            'visitor_id' => $request->attributes->get(EnsureVisitorId::ATTRIBUTE) ?? (string) Str::uuid(),
            'user_id' => $request->user()?->id,
            'property_id' => $property instanceof Property ? $property->id : null,
            'url' => Str::limit($request->fullUrl(), 2000, ''),
            'route_name' => $request->route()?->getName(),
            'referrer' => $this->externalReferrer($request),
            'source' => $this->source($request)->value,
            'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
            'ip_hash' => PageVisit::hashIp($request->ip()),
            'is_pwa' => $this->isPwa($request),
            'created_at' => now()->toDateTimeString(),
        ];
    }

    /** Referrer uniquement s'il vient d'un autre site (les navigations internes ne sont pas des sources). */
    private function externalReferrer(Request $request): ?string
    {
        $referrer = $request->headers->get('referer');

        if (! $referrer || parse_url($referrer, PHP_URL_HOST) === $request->getHost()) {
            return null;
        }

        return Str::limit($referrer, 2000, '');
    }

    private function source(Request $request): TrafficSource
    {
        $utm = $request->query('utm_source');
        $referrer = $this->externalReferrer($request);

        // Nouvelle arrivée (lien externe ou campagne) : on (re)détermine la source de la session
        if (filled($utm) || $referrer !== null) {
            $source = TrafficSource::detect($referrer, is_string($utm) ? $utm : null);
            $request->session()->put(self::SESSION_SOURCE, $source->value);

            return $source;
        }

        return TrafficSource::tryFrom((string) $request->session()->get(self::SESSION_SOURCE)) ?? TrafficSource::Direct;
    }

    /** Application installée : ?source=pwa (start_url du manifest), cookie JS standalone, ou application Android (TWA). */
    private function isPwa(Request $request): bool
    {
        if ($request->query('source') === 'pwa' || str_starts_with((string) $request->headers->get('referer'), 'android-app://')) {
            $request->session()->put(self::SESSION_PWA, true);
        }

        return (bool) $request->session()->get(self::SESSION_PWA, false)
            || $request->cookie(self::PWA_COOKIE) === '1';
    }
}
