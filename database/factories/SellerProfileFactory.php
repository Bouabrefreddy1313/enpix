<?php

namespace Database\Factories;

use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SellerProfile>
 */
class SellerProfileFactory extends Factory
{
    protected $model = SellerProfile::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => 'particulier',
            'agency_name' => null,
            'commune' => fake()->randomElement(config('immo.communes')),
            'whatsapp' => UserFactory::ivorianPhone(),
        ];
    }

    public function agency(): static
    {
        return $this->state(fn () => ['type' => 'agence', 'agency_name' => 'Agence '.fake()->lastName()]);
    }

    public function verified(): static
    {
        return $this->state(fn () => ['is_verified' => true]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['suspended_at' => now()]);
    }
}
