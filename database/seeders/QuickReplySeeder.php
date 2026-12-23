<?php

namespace Database\Seeders;

use App\Models\QuickReply;
use Illuminate\Database\Seeder;

class QuickReplySeeder extends Seeder
{
    /** Réponses rapides de l'agence (modifiables dans la messagerie admin). Aucune condition chiffrée imposée. */
    public const DEFAULTS = [
        'Bonjour, oui le logement est toujours disponible. Quand souhaitez-vous le visiter ?',
        'Nous pouvons organiser la visite cette semaine. Quel jour et quelle heure vous conviennent ?',
        'Le coût d\'entrée (caution, avance et frais d\'agence) est détaillé sur l\'annonce, dans « Pour entrer ». Souhaitez-vous que je vous le confirme ?',
        'Je transmets votre proposition de loyer au propriétaire et je reviens vers vous rapidement.',
        'Je vous envoie la localisation exacte sur WhatsApp. Pouvez-vous me confirmer votre numéro ?',
        'Désolé, ce logement vient d\'être loué. Je peux vous proposer des logements similaires dans le même quartier.',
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
