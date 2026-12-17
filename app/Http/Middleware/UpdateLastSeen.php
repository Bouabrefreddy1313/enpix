<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Met à jour users.last_seen_at (au plus une fois par minute) — sert à l'indicateur "En ligne".
 */
class UpdateLastSeen
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ($user->last_seen_at === null || $user->last_seen_at->lt(now()->subMinute()))) {
            // Requête directe : ne touche pas users.updated_at
            DB::table('users')->where('id', $user->id)->update(['last_seen_at' => now()]);
            $user->last_seen_at = now();
            $user->syncOriginalAttribute('last_seen_at');
        }

        return $next($request);
    }
}
