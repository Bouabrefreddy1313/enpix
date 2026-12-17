<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Pages légales (liens de la case à cocher de l'inscription)
|--------------------------------------------------------------------------
| Textes types : à faire relire et compléter (raison sociale, adresse, RCCM) avant la mise en ligne.
*/

$app = config('app.name');

Route::view('/conditions', 'legal.page', [
    'title' => 'Conditions d\'utilisation',
    'updated' => '19 décembre 2026',
    'sections' => [
        ['Objet', [
            "Les présentes conditions encadrent l'utilisation de l'application {$app}, qui présente des biens immobiliers à louer ou à vendre à Abidjan et permet d'échanger avec notre agence.",
            "En créant un compte, vous acceptez ces conditions sans réserve.",
        ]],
        ['Compte utilisateur', [
            "L'inscription est gratuite. Vous vous engagez à fournir des informations exactes (nom, numéro de téléphone, adresse e-mail) et à garder votre mot de passe confidentiel.",
            "Vous êtes responsable de l'activité de votre compte. Signalez-nous sans délai toute utilisation non autorisée.",
        ]],
        ['Annonces', [
            "Les annonces sont publiées par notre agence. Nous faisons le maximum pour qu'elles soient exactes et à jour, mais les prix, disponibilités et caractéristiques peuvent évoluer : seuls les documents signés lors de la transaction font foi.",
        ]],
        ['Messagerie', [
            "La messagerie sert à échanger avec l'agence au sujet des biens. Tout message injurieux, frauduleux ou sans rapport avec l'objet du service peut entraîner la suspension du compte.",
        ]],
        ['Responsabilité', [
            "{$app} ne saurait être tenu responsable d'une interruption temporaire du service, notamment pour maintenance, ni d'un usage de l'application non conforme aux présentes conditions.",
        ]],
        ['Droit applicable', [
            "Les présentes conditions sont soumises au droit ivoirien. Tout litige relève des juridictions compétentes d'Abidjan, après une tentative de règlement amiable.",
        ]],
    ],
])->name('legal.terms');

Route::view('/confidentialite', 'legal.page', [
    'title' => 'Politique de confidentialité',
    'updated' => '19 décembre 2026',
    'sections' => [
        ['Données collectées', [
            "Lors de votre inscription : nom complet, numéro de téléphone, adresse e-mail et mot de passe (enregistré de façon chiffrée, jamais lisible). Lors de l'utilisation : vos favoris, vos messages et des statistiques de visite anonymisées.",
        ]],
        ['Utilisation', [
            "Vos données servent uniquement à gérer votre compte, à répondre à vos demandes, à organiser les visites et, si vous l'acceptez, à vous envoyer des notifications sur les biens qui vous intéressent.",
            "Elles ne sont ni vendues ni cédées à des tiers.",
        ]],
        ['Conservation', [
            "Les données sont conservées tant que votre compte est actif. Les statistiques de visite sont supprimées après 12 mois. Vous pouvez supprimer votre compte à tout moment depuis votre profil.",
        ]],
        ['Vos droits', [
            "Conformément à la loi n° 2013-450 du 19 juin 2013 relative à la protection des données à caractère personnel, vous disposez d'un droit d'accès, de rectification, d'opposition et de suppression de vos données. Pour l'exercer, contactez-nous via la messagerie de l'application.",
        ]],
        ['Sécurité', [
            "Les échanges sont chiffrés (HTTPS), les mots de passe sont hachés et l'accès aux données est réservé à l'équipe de l'agence.",
        ]],
    ],
])->name('legal.privacy');
