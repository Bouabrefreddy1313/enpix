<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Références des annonces
    |--------------------------------------------------------------------------
    | Format : IMM-0001 (générée automatiquement à partir de l'id).
    */
    'reference_prefix' => 'IMM',
    'reference_padding' => 4,

    'currency' => 'FCFA',

    /*
    |--------------------------------------------------------------------------
    | Contact
    |--------------------------------------------------------------------------
    | Numéro WhatsApp au format international, chiffres uniquement (ex. 2250700000000).
    */
    // Numéro de l'agence EnPix affiché sur les annonces (« Appeler ») — jamais celui du vendeur
    'phone' => env('AGENCY_PHONE', env('IMMO_PHONE', '+225 07 00 00 00 00')),
    'whatsapp' => env('IMMO_WHATSAPP', '2250700000000'),
    'whatsapp_message' => 'Bonjour, je cherche un logement à louer à Abidjan.',

    'default_city' => 'Abidjan',

    /*
    |--------------------------------------------------------------------------
    | Notifications push (Web Push)
    |--------------------------------------------------------------------------
    | notify_favorites : prévenir les clients quand une annonce semblable à leurs
    | favoris (même commune et même type) est publiée.
    */
    /*
    |--------------------------------------------------------------------------
    | Sécurité
    |--------------------------------------------------------------------------
    | csp : envoyer l'en-tête Content-Security-Policy (activé par défaut en production).
    */
    'security' => [
        'csp' => (bool) env('SECURITY_CSP', env('APP_ENV') === 'production'),
    ],

    'push' => [
        'notify_favorites' => (bool) env('PUSH_NOTIFY_FAVORITES', true),
        // Alertes « nouvelle annonce » : annonceurs suivis, zones surveillées, biens proches des favoris
        'new_listing_alerts' => (bool) env('PUSH_NEW_LISTING_ALERTS', env('PUSH_NOTIFY_FAVORITES', true)),
    ],

    /*
    |--------------------------------------------------------------------------
    | Communes / zones proposées dans les formulaires et filtres
    |--------------------------------------------------------------------------
    | La colonne properties.commune reste une chaîne libre : cette liste sert de
    | référence pour les <select> et la validation (Rule::in).
    */
    // Noms affichés ; les slugs d'URL et le voisinage sont dans config/location.php
    'communes' => [
        'Abobo',
        'Adjamé',
        'Anyama',
        'Attécoubé',
        'Bingerville',
        'Cocody',
        'Grand-Bassam',
        'Koumassi',
        'Marcory',
        'Plateau',
        'Port-Bouët',
        'Songon',
        'Treichville',
        'Yopougon',
    ],

    /*
    |--------------------------------------------------------------------------
    | Médias
    |--------------------------------------------------------------------------
    */
    'media' => [
        'image_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
        'image_max_kb' => 10 * 1024,   // 10 Mo
        'video_mimes' => ['video/mp4', 'video/quicktime'],
        'video_max_kb' => 100 * 1024,  // 100 Mo
        'attachment_mimes' => [
            'image/jpeg', 'image/png', 'image/webp',
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ],
        'attachment_max_kb' => 10 * 1024, // 10 Mo
    ],

];
