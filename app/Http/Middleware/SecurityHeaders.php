<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité HTTP sur toutes les réponses web.
 *
 * La Content-Security-Policy n'est envoyée qu'en production (le serveur Vite de développement
 * la ferait échouer). Alpine.js (build standard) et Livewire nécessitent 'unsafe-eval' / 'unsafe-inline'.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), payment=(), usb=(), geolocation=(self)',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        // HSTS : uniquement en HTTPS (indispensable pour la PWA et les notifications push)
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        if (config('immo.security.csp') && ! $response->headers->has('Content-Security-Policy')) {
            $headers['Content-Security-Policy'] = $this->contentSecurityPolicy();
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        // Pas de signature du serveur
        $response->headers->remove('X-Powered-By');

        return $response;
    }

    private function contentSecurityPolicy(): string
    {
        $reverb = sprintf('%s://%s:%s',
            config('broadcasting.connections.reverb.options.scheme') === 'https' ? 'wss' : 'ws',
            config('broadcasting.connections.reverb.options.host'),
            config('broadcasting.connections.reverb.options.port'),
        );

        return implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "form-action 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' data: https://fonts.gstatic.com",
            "img-src 'self' data: blob: https:",
            "media-src 'self' blob:",
            "connect-src 'self' {$reverb} https://cdn.plyr.io",
            "frame-src 'self' https://www.openstreetmap.org",
            "worker-src 'self'",
            "manifest-src 'self'",
            'upgrade-insecure-requests',
        ]);
    }
}
