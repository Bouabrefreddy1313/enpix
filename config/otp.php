<?php

/*
|--------------------------------------------------------------------------
| Connexion par code à usage unique (OTP)
|--------------------------------------------------------------------------
| OTP_DRIVER :
|   log       développement : le code est écrit dans storage/logs/laravel.log (aucun envoi)
|   sms       fournisseur SMS HTTP (OTP_SMS_*)
|   whatsapp  WhatsApp Business Cloud API de Meta (OTP_WHATSAPP_*), bascule vers le SMS en cas d'échec
| Avec "sms" ou "whatsapp", l'utilisateur choisit son canal ; les deux doivent être configurés pour
| proposer WhatsApp (sinon seul le SMS est proposé).
*/

return [
    // Connexion par code activée ? Désactivée pour le moment : inscription / connexion classiques
    // (numéro + e-mail + mot de passe). Passer OTP_ENABLED=true quand un fournisseur SMS est branché.
    'enabled' => (bool) env('OTP_ENABLED', false),

    'driver' => env('OTP_DRIVER', 'log'),

    'length' => 6,
    'ttl_seconds' => 300,          // validité du code : 5 minutes
    'max_attempts' => 5,           // essais par code
    'resend_seconds' => 60,        // délai avant « Renvoyer le code »

    'limits' => [
        'per_phone' => 3,          // envois par numéro…
        'per_phone_minutes' => 15, // … toutes les 15 minutes
        'per_ip' => 10,            // envois par adresse IP…
        'per_ip_minutes' => 60,    // … par heure
    ],

    // Anti-robots : délai minimal (secondes) entre l'affichage du formulaire et la demande de code
    'min_fill_seconds' => 2,

    // « Rester connecté » : durée de la connexion (jours)
    'remember_days' => 90,

    /*
    | Envoi : "sync" (immédiat, recommandé sur l'hébergement mutualisé où la file n'est traitée qu'une fois par minute)
    | ou "queue" (file prioritaire "otp", envoyée en direct si la file a du retard).
    */
    'delivery' => env('OTP_DELIVERY', 'sync'),
    'queue' => 'otp',
    'queue_max_delay_seconds' => 20,

    'sms' => [
        // Fournisseur SMS générique (agrégateur ivoirien, Twilio, Orange SMS API…) : requête HTTP configurable
        'url' => env('OTP_SMS_URL'),
        'method' => env('OTP_SMS_METHOD', 'POST'),              // POST | GET
        'format' => env('OTP_SMS_FORMAT', 'json'),              // json | form | query
        'api_key' => env('OTP_SMS_API_KEY'),
        'auth_header' => env('OTP_SMS_AUTH_HEADER', 'Authorization'), // en-tête de la clé
        'auth_prefix' => env('OTP_SMS_AUTH_PREFIX', 'Bearer '),        // préfixe ("Bearer ", "Basic ", "")
        'sender' => env('OTP_SMS_SENDER', 'EnPix'),             // expéditeur (11 caractères max)
        // Noms des champs attendus par le fournisseur
        'to_field' => env('OTP_SMS_TO_FIELD', 'to'),
        'message_field' => env('OTP_SMS_MESSAGE_FIELD', 'message'),
        'sender_field' => env('OTP_SMS_SENDER_FIELD', 'from'),
        // Format du numéro : e164 (+2250708123456) | international (2250708123456) | national (0708123456)
        'number_format' => env('OTP_SMS_NUMBER_FORMAT', 'e164'),
        'timeout' => 10,
    ],

    'whatsapp' => [
        'token' => env('OTP_WHATSAPP_TOKEN'),                   // jeton d'accès permanent (utilisateur système)
        'phone_number_id' => env('OTP_WHATSAPP_PHONE_NUMBER_ID'),
        'template' => env('OTP_WHATSAPP_TEMPLATE', 'code_connexion'), // modèle « Authentification » approuvé
        'language' => env('OTP_WHATSAPP_LANGUAGE', 'fr'),
        'api_version' => env('OTP_WHATSAPP_API_VERSION', 'v21.0'),
        'timeout' => 10,
    ],

    // Message SMS (et journal) — :code et :minutes sont remplacés
    'message' => ':code est votre code de connexion EnPix. Il expire dans :minutes min. Ne le communiquez à personne.',
];
