<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Identifiant visiteur anonyme (vues uniques, statistiques)
        // URL canoniques (minuscules), redirections 301 / 410, X-Robots-Tag des zones privées
        // (global : doit passer AVANT la recherche de route, sinon une ancienne URL donnerait un 404)
        $middleware->prepend(\App\Http\Middleware\HandleRedirects::class);

        $middleware->web(append: [
            \App\Http\Middleware\EnsureVisitorId::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\SecurityHeaders::class,
        ]);

        // Cookie posé par le JavaScript (mode application installée) : non chiffré
        $middleware->encryptCookies(except: [\App\Http\Middleware\TrackVisit::PWA_COOKIE]);

        // Attention : un seul appel à alias() (un second appel remplacerait le premier)
        $middleware->alias([
            // Statistiques de visite des pages publiques
            'track' => \App\Http\Middleware\TrackVisit::class,
            // Rôle unique du compte : account:vendeur, account:client,vendeur
            'account' => \App\Http\Middleware\EnsureAccountType::class,
            // spatie/laravel-permission
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
