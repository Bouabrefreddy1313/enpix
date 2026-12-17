<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identifiant anonyme du visiteur (UUID en cookie, 1 an).
 * Sert au comptage des vues et aux statistiques, sans stocker de donnée personnelle.
 */
class EnsureVisitorId
{
    public const COOKIE = 'visitor_id';

    public const ATTRIBUTE = 'visitor_id';

    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->cookie(self::COOKIE);

        if (! is_string($id) || ! Str::isUuid($id)) {
            $id = (string) Str::uuid();
            Cookie::queue(Cookie::make(self::COOKIE, $id, minutes: 60 * 24 * 365, httpOnly: true, sameSite: 'lax'));
        }

        $request->attributes->set(self::ATTRIBUTE, $id);

        return $next($request);
    }
}
