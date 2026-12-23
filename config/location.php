<?php

/*
|--------------------------------------------------------------------------
| EnPix — Location de logements à Abidjan
|--------------------------------------------------------------------------
| Règles métier et référentiels de l'activité (aucune valeur en dur dans le code).
| Les URL utilisent les "slug" ci-dessous : ne les changez pas une fois en ligne
| (sinon, ajoutez une redirection 301 dans Admin → SEO → Redirections).
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Coût d'entrée : limites acceptées
    |--------------------------------------------------------------------------
    | Au-delà, l'annonce reste enregistrable mais un avertissement s'affiche
    | au vendeur (formulaire) et à l'admin (validation).
    */
    'limits' => [
        'deposit_months_max' => (int) env('LOCATION_MAX_CAUTION_MOIS', 3),
        'advance_months_max' => (int) env('LOCATION_MAX_AVANCE_MOIS', 3),
        // Frais d'agence exprimés en mois de loyer
        'agency_fee_months_max' => (int) env('LOCATION_MAX_FRAIS_AGENCE_MOIS', 1),
    ],

    /*
    |--------------------------------------------------------------------------
    | Annonces louées
    |--------------------------------------------------------------------------
    | Une annonce louée reste en ligne N jours (bandeau "loué" + logements similaires),
    | puis redirige en 301 vers la page commune / type correspondante.
    */
    'rented_retention_days' => 60,

    /** Nombre minimal d'annonces disponibles pour indexer une page commune / quartier / type sans texte rédigé. */
    'landing_min_listings' => 3,

    /*
    |--------------------------------------------------------------------------
    | Communes desservies (slug d'URL => nom affiché)
    |--------------------------------------------------------------------------
    */
    'communes' => [
        'abobo' => 'Abobo',
        'adjame' => 'Adjamé',
        'anyama' => 'Anyama',
        'attecoube' => 'Attécoubé',
        'bingerville' => 'Bingerville',
        'cocody' => 'Cocody',
        'grand-bassam' => 'Grand-Bassam',
        'koumassi' => 'Koumassi',
        'marcory' => 'Marcory',
        'plateau' => 'Plateau',
        'port-bouet' => 'Port-Bouët',
        'songon' => 'Songon',
        'treichville' => 'Treichville',
        'yopougon' => 'Yopougon',
    ],

    /** Communes voisines (maillage interne des pages commune). Modifiable librement. */
    'neighbors' => [
        'abobo' => ['anyama', 'adjame', 'cocody', 'yopougon'],
        'adjame' => ['plateau', 'abobo', 'attecoube', 'cocody'],
        'anyama' => ['abobo', 'yopougon', 'bingerville'],
        'attecoube' => ['adjame', 'plateau', 'yopougon'],
        'bingerville' => ['cocody', 'anyama', 'grand-bassam'],
        'cocody' => ['plateau', 'adjame', 'bingerville', 'marcory', 'abobo'],
        'grand-bassam' => ['port-bouet', 'bingerville'],
        'koumassi' => ['marcory', 'port-bouet', 'treichville'],
        'marcory' => ['koumassi', 'treichville', 'cocody', 'port-bouet'],
        'plateau' => ['adjame', 'cocody', 'treichville', 'attecoube'],
        'port-bouet' => ['koumassi', 'marcory', 'grand-bassam'],
        'songon' => ['yopougon', 'anyama'],
        'treichville' => ['plateau', 'marcory', 'koumassi'],
        'yopougon' => ['attecoube', 'abobo', 'songon', 'adjame'],
    ],

    /** Anciennes communes de la base devenues des quartiers (migration de données). */
    'commune_aliases' => [
        'Riviera' => 'Cocody',
    ],

    /*
    |--------------------------------------------------------------------------
    | Légendes des photos (texte alternatif et nom de fichier)
    |--------------------------------------------------------------------------
    */
    'photo_captions' => [
        'facade' => 'Façade',
        'salon' => 'Salon',
        'chambre' => 'Chambre',
        'cuisine' => 'Cuisine',
        'douche' => 'Douche',
        'toilettes' => 'Toilettes',
        'cour' => 'Cour',
        'balcon' => 'Balcon',
        'vue' => 'Vue',
        'autre' => 'Photo',
    ],

    /** Messages rapides proposés au client dans le chat. */
    /*
    | Infos du quartier saisies sur l'annonce (bloc « Le quartier » de la fiche) : clé => [libellé, icône]
    */
    'road_distances' => [
        'bord_route' => ['En bord de route', 'map-pin'],
        'moins_200' => ['À moins de 200 m du goudron', 'map-pin'],
        '200_500' => ['À 200-500 m du goudron', 'map-pin'],
        'plus_500' => ['À plus de 500 m du goudron', 'map-pin'],
    ],
    'rainy_access' => [
        'bon' => ['Bon accès en saison des pluies', 'check-circle'],
        'moyen' => ['Accès moyen en saison des pluies', 'exclamation-circle'],
        'difficile' => ['Accès difficile en saison des pluies', 'exclamation-triangle'],
    ],
    'transports' => [
        'gbaka' => ['Gbaka', 'truck'],
        'woro_woro' => ['Woro-woro', 'truck'],
        'bus' => ['Bus', 'truck'],
        'bateau_bus' => ['Bateau-bus', 'lifebuoy'],
    ],
    'nearby' => [
        'commerces' => ['Commerces', 'shopping-bag'],
        'ecoles' => ['Écoles', 'academic-cap'],
        'sante' => ['Santé (pharmacie, clinique)', 'heart'],
    ],

    'quick_replies' => [
        'Le logement est-il toujours disponible ?',
        'Peut-on visiter cette semaine ?',
        'Combien faut-il pour entrer ?',
        'Le loyer est-il négociable ?',
    ],

    /*
    |--------------------------------------------------------------------------
    | IndexNow (Bing, Yandex…) : signale immédiatement les pages ajoutées / retirées
    |--------------------------------------------------------------------------
    | Clé = chaîne de 8 à 128 caractères [a-z0-9-] (servie à /{clé}.txt). Vide = désactivé.
    */
    'indexnow_key' => env('INDEXNOW_KEY'),

];
