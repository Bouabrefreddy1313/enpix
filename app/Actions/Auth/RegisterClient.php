<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rules\Password;

/**
 * Inscription d'un client (page /register et modal de connexion rapide, via App\Livewire\Forms\RegisterForm).
 */
class RegisterClient
{
    /** Inscriptions autorisées par adresse IP et par heure. */
    public const MAX_PER_HOUR = 5;

    /** Délai minimal (secondes) entre l'affichage du formulaire et l'envoi : un humain met plus de temps. */
    public const MIN_FILL_SECONDS = 2;

    /**
     * Anti-spam : limitation par IP, champ piège (honeypot) invisible et délai minimal.
     *
     * @throws ValidationException
     */
    public static function guard(string $honeypot, int $formStartedAt, ?string $ip, string $errorKey = 'email'): void
    {
        $key = self::throttleKey($ip);

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            throw ValidationException::withMessages([
                $errorKey => 'Trop d\'inscriptions depuis cette connexion. Réessayez dans '.ceil(RateLimiter::availableIn($key) / 60).' min.',
            ]);
        }

        if ($honeypot !== '' || (now()->timestamp - $formStartedAt) < self::MIN_FILL_SECONDS) {
            RateLimiter::hit($key, 3600); // les robots consomment aussi le quota

            // Message volontairement vague : ne pas renseigner les robots
            throw ValidationException::withMessages([$errorKey => 'Inscription impossible pour le moment. Réessayez dans un instant.']);
        }
    }

    /**
     * Règles de validation (partagées par la page d'inscription et le modal).
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail) {
                $phone = PhoneNumber::normalize((string) $value, mobileOnly: true);

                if ($phone === null) {
                    $fail('Numéro invalide : 10 chiffres commençant par 01, 05 ou 07.');
                } elseif (User::query()->where('phone', $phone)->exists()) {
                    $fail('Ce numéro est déjà associé à un compte.');
                }
            }],
            'email' => ['required', 'string', 'email', 'max:255', function (string $attribute, mixed $value, Closure $fail) {
                if (User::query()->where('email', Str::lower(trim((string) $value)))->exists()) {
                    $fail('Cette adresse e-mail est déjà utilisée.');
                }
            }],
            'password' => ['required', 'string', 'max:255', Password::defaults()],
            'password_confirmation' => ['required', 'same:password'],
            'terms' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'password.regex' => 'Le mot de passe doit contenir au moins une majuscule.',
            'password_confirmation.same' => 'Les mots de passe ne correspondent pas.',
            'terms.accepted' => 'Vous devez accepter les conditions d\'utilisation et la politique de confidentialité.',
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'name' => 'nom complet',
            'phone' => 'numéro de téléphone',
            'email' => 'adresse e-mail',
            'password' => 'mot de passe',
            'password_confirmation' => 'confirmation du mot de passe',
            'terms' => 'conditions d\'utilisation',
        ];
    }

    /**
     * @param  array{name: string, phone: string, email: string, password: string}  $data  données validées
     */
    public function handle(array $data, ?string $ip = null): User
    {
        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => Str::squish($data['name']),
                'phone' => PhoneNumber::normalize($data['phone'], mobileOnly: true),
                'email' => Str::lower(trim($data['email'])),
                'password' => $data['password'], // cast "hashed"
            ]);

            $user->assignRole(User::ROLE_CLIENT);

            return $user;
        });

        RateLimiter::hit(self::throttleKey($ip ?? request()->ip()), 3600);

        event(new Registered($user));

        return $user;
    }

    private static function throttleKey(?string $ip): string
    {
        return 'register:'.($ip ?? 'unknown');
    }
}
