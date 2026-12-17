<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    private const FIRST_NAMES = [
        'Kouassi', 'Aya', 'Konan', 'Adjoua', 'Yao', 'Affoué', 'Koffi', 'Amenan', 'Moussa', 'Fatou',
        'Ibrahim', 'Mariam', 'Serge', 'Christelle', 'Jean-Marc', 'Awa', 'Didier', 'Nadège', 'Lassina', 'Bintou',
    ];

    private const LAST_NAMES = [
        'Kouamé', 'Koné', 'Traoré', 'Yao', 'N\'Guessan', 'Coulibaly', 'Bamba', 'Ouattara', 'Kouadio', 'Diabaté',
        'Touré', 'Gnagne', 'Aka', 'Brou', 'Ehui', 'Diallo', 'Kra', 'Assi', 'Tanoh', 'Zadi',
    ];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(self::FIRST_NAMES).' '.fake()->randomElement(self::LAST_NAMES),
            'email' => fake()->unique()->safeEmail(),
            'phone' => static::ivorianPhone(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'last_seen_at' => fake()->optional(0.7)->dateTimeBetween('-10 days'),
        ];
    }

    /** Numéro mobile ivoirien (préfixes 01, 05, 07) au format de stockage : "+2250708123456". */
    public static function ivorianPhone(): string
    {
        return '+225'.fake()->unique()->numerify(fake()->randomElement(['01', '05', '07']).'########');
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
