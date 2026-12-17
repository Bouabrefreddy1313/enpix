<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mode de la messagerie
    |--------------------------------------------------------------------------
    | reverb  : temps réel (Laravel Reverb + Echo). Nécessite "php artisan reverb:start"
    |           lancé en permanence (Supervisor sur un VPS, voir deploy/supervisor).
    | polling : repli pour hébergement mutualisé (aucun processus permanent) :
    |           le chat ouvert se rafraîchit toutes les 5 s, les badges toutes les 20 s.
    |
    | Le mode est lu à l'exécution : changer CHAT_DRIVER ne demande pas de rebuild Vite.
    */
    'driver' => env('CHAT_DRIVER', 'reverb') === 'polling' ? 'polling' : 'reverb',

    'poll' => [
        'chat' => (int) env('CHAT_POLL_CHAT_SECONDS', 5),
        'badges' => (int) env('CHAT_POLL_BADGE_SECONDS', 20),
    ],

    /** Durée d'affichage de "en train d'écrire…" après le dernier signal (ms). */
    'typing_timeout_ms' => 3500,

];
