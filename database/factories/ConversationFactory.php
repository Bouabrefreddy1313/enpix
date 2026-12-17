<?php

namespace Database\Factories;

use App\Enums\ConversationStatus;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Conversation>
 */
class ConversationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'user_id' => User::factory(),
            'last_message_at' => fake()->dateTimeBetween('-20 days'),
            'admin_unread_count' => 0,
            'client_unread_count' => 0,
            'status' => ConversationStatus::Ouverte,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn () => ['status' => ConversationStatus::Fermee]);
    }
}
