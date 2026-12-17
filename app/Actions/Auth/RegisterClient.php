<?php

namespace App\Actions\Auth;

use App\Enums\SellerType;
use App\Models\SellerProfile;
use App\Models\User;
use App\Notifications\SellerRegistered;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Closure;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rules\Password;

/**
 * Inscription d'un client OU d'un vendeur (page /register et modal de connexion rapide,
 * via App\Livewire\Forms\RegisterForm). Un seul rôle par compte.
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

            // Type de compte et, pour un vendeur, son profil (jamais montré aux clients)
            'account_type' => ['required', Rule::in([User::ROLE_CLIENT, User::ROLE_SELLER])],
            ...self::sellerRules(prefix: 'account_type'),
        ];
    }

    /**
     * Profil vendeur (inscription, ou client qui devient vendeur).
     *
     * @param  string|null  $prefix  champ "account_type" : règles appliquées seulement pour un vendeur
     * @return array<string, mixed>
     */
    public static function sellerRules(?string $prefix = null): array
    {
        $only = $prefix ? ['exclude_unless:'.$prefix.','.User::ROLE_SELLER] : [];

        return [
            'seller_type' => [...$only, 'required', Rule::enum(SellerType::class)],
            'agency_name' => [...$only, 'nullable', 'required_if:seller_type,'.SellerType::Agence->value, 'string', 'max:150'],
            'commune' => [...$only, 'required', 'string', Rule::in(config('immo.communes'))],
            'whatsapp' => [...$only, 'required', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail) {
                if (PhoneNumber::normalize((string) $value, mobileOnly: true) === null) {
                    $fail('Numéro WhatsApp invalide : 10 chiffres commençant par 01, 05 ou 07.');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'password.regex' => 'Le mot de passe doit contenir au moins une majuscule.',
            'password_confirmation.same' => 'Les mots de passe ne correspondent pas.',
            'terms.accepted' => 'Vous devez accepter les conditions d\'utilisation et la politique de confidentialité.',
            'agency_name.required_if' => 'Indiquez le nom de votre agence.',
            'account_type.required' => 'Choisissez « Je cherche un logement » ou « Je propose un bien ».',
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
            'account_type' => 'type de compte',
            'seller_type' => 'type de vendeur',
            'agency_name' => 'nom de l\'agence',
            'commune' => 'commune',
            'whatsapp' => 'numéro WhatsApp',
        ];
    }

    /**
     * @param  array{name: string, phone: string, email: string, password: string, account_type?: string}  $data  données validées
     */
    public function handle(array $data, ?string $ip = null): User
    {
        $isSeller = ($data['account_type'] ?? User::ROLE_CLIENT) === User::ROLE_SELLER;

        $user = DB::transaction(function () use ($data, $isSeller) {
            $user = User::create([
                'name' => Str::squish($data['name']),
                'phone' => PhoneNumber::normalize($data['phone'], mobileOnly: true),
                'email' => Str::lower(trim($data['email'])),
                'password' => $data['password'], // cast "hashed"
            ]);

            // Rôle créé s'il manque (seeder des rôles pas encore lancé en production) : jamais d'erreur 500
            $user->assignRole(Role::findOrCreate($isSeller ? User::ROLE_SELLER : User::ROLE_CLIENT, 'web'));

            if ($isSeller) {
                self::saveSellerProfile($user, $data);
            }

            return $user;
        });

        RateLimiter::hit(self::throttleKey($ip ?? request()->ip()), 3600);

        event(new Registered($user));

        if ($isSeller) {
            self::notifyNewSeller($user);
        }

        return $user;
    }

    /** Crée ou met à jour le profil vendeur (champs autorisés uniquement). */
    public static function saveSellerProfile(User $user, array $data): SellerProfile
    {
        $type = SellerType::from($data['seller_type']);

        return $user->sellerProfile()->updateOrCreate([], [
            'type' => $type,
            'agency_name' => $type === SellerType::Agence ? Str::squish((string) ($data['agency_name'] ?? '')) : null,
            'commune' => $data['commune'],
            'whatsapp' => PhoneNumber::normalize($data['whatsapp'], mobileOnly: true),
        ]);
    }

    /** Prévient les admins (cloche + e-mail). */
    public static function notifyNewSeller(User $seller): void
    {
        $admins = User::role(User::ROLE_ADMIN)->get();

        if ($admins->isNotEmpty()) {
            rescue(fn () => Notification::send($admins, new SellerRegistered($seller->load('sellerProfile'))), report: true);
        }
    }

    private static function throttleKey(?string $ip): string
    {
        return 'register:'.($ip ?? 'unknown');
    }
}
