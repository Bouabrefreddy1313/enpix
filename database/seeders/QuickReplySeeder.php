<?php

namespace Database\Seeders;

use App\Models\QuickReply;
use Illuminate\Database\Seeder;

class QuickReplySeeder extends Seeder
{
    public const DEFAULTS = [
        'Bonjour, oui le bien est toujours disponible. Quand souhaitez-vous visiter ?',
        'Les visites ont lieu du lundi au samedi, de 9 h à 17 h. Quel créneau vous convient ?',
        'Pour la location, prévoyez 2 mois de caution, 2 mois d\'avance et 1 mois de frais d\'agence.',
        'Le prix est légèrement négociable selon la durée du bail. Quelle est votre proposition ?',
        'Je vous envoie la localisation exacte sur WhatsApp. Pouvez-vous me confirmer votre numéro ?',
        'Désolé, ce bien vient d\'être réservé. Je peux vous proposer des biens similaires dans le même quartier.',
    ];

    public function run(): void
    {
        if (QuickReply::query()->exists()) {
            return;
        }

        foreach (self::DEFAULTS as $position => $body) {
            QuickReply::create(['body' => $body, 'position' => $position]);
        }
    }
}
