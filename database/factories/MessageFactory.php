<?php

namespace Database\Factories;

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Message>
 */
class MessageFactory extends Factory
{
    public const CLIENT_LINES = [
        'Bonjour, le bien est-il toujours disponible ?',
        'Bonsoir, est-ce que le prix est négociable ?',
        'Combien de mois de caution et d\'avance faut-il prévoir ?',
        'Est-ce qu\'il y a un groupe électrogène et un forage ?',
        'Je souhaiterais organiser une visite ce samedi, c\'est possible ?',
        'Le quartier est-il calme la nuit ?',
        'Le parking peut accueillir combien de véhicules ?',
        'Merci pour votre retour rapide 🙏',
    ];

    public const ADMIN_LINES = [
        'Bonjour, oui le bien est toujours disponible.',
        'Le prix est légèrement négociable selon la durée du bail.',
        'Il faut prévoir 2 mois de caution et 2 mois d\'avance, plus 1 mois d\'agence.',
        'Oui, la résidence dispose d\'un groupe électrogène et d\'un forage.',
        'Samedi à 10h, cela vous convient ? Je vous enverrai la localisation.',
        'Le quartier est très calme et sécurisé, avec un gardien 24h/24.',
        'Avec plaisir, n\'hésitez pas si vous avez d\'autres questions.',
    ];

    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'sender_id' => User::factory(),
            'body' => fake()->randomElement(self::CLIENT_LINES),
            'type' => MessageType::Texte,
            'read_at' => null,
        ];
    }

    public function read(): static
    {
        return $this->state(fn () => ['read_at' => now()]);
    }
}
