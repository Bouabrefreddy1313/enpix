<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accès par rôle unique de l'utilisateur (admin, vendeur, client).
 *   ->middleware('account:vendeur')         espace vendeur
 *   ->middleware('account:client,vendeur')  messagerie, favoris
 * Contrairement au middleware "role" de spatie, un compte sans rôle est traité comme un client.
 * Les admins gardent l'accès à /admin (middleware role:admin).
 */
class EnsureAccountType
{
    public function handle(Request $request, Closure $next, string ...$types): Response
    {
        $user = $request->user();

        abort_unless($user && in_array($user->primaryRole(), $types, true), 403, 'Cette page n\'est pas accessible avec votre compte.');

        return $next($request);
    }
}
