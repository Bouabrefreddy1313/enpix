<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Connexion / création de compte après vérification d'un code OTP.
 * Numéro vérifié mémorisé en session (10 min) entre la saisie du code et l'écran « Comment vous appelez-vous ? ».
 */
class OtpSignIn
{
    public const VERIFIED_KEY = 'otp.verified_phone';

    public static function rememberVerified(string $phone): void
    {
        session()->put(self::VERIFIED_KEY, ['phone' => $phone, 'until' => now()->addMinutes(10)->timestamp]);
    }

    public static function verifiedPhone(): ?string
    {
        $data = session()->get(self::VERIFIED_KEY);

        return is_array($data) && ($data['until'] ?? 0) >= now()->timestamp ? ($data['phone'] ?? null) : null;
    }

    /** Ouvre la session (« Rester connecté » : 90 jours par défaut, config/otp.php). */
    public function login(User $user, bool $remember = true): User
    {
        if (! $user->phone_verified_at) {
            $user->forceFill(['phone_verified_at' => now()])->save();
        }

        $guard = Auth::guard('web');
        if (method_exists($guard, 'setRememberDuration')) {
            $guard->setRememberDuration((int) config('otp.remember_days', 90) * 24 * 60);
        }

        $guard->login($user, $remember);
        Session::regenerate();
        session()->forget(self::VERIFIED_KEY);

        return $user;
    }

    /** Nouveau compte client avec le numéro vérifié (nom seul, e-mail facultatif, sans mot de passe). */
    public function register(string $phone, string $name, ?string $email = null): User
    {
        return DB::transaction(function () use ($phone, $name, $email) {
            $user = new User;
            $user->forceFill([
                'name' => Str::squish($name),
                'phone' => PhoneNumber::normalize($phone, mobileOnly: true) ?? $phone,
                'phone_verified_at' => now(),
                'email' => filled($email) ? Str::lower(trim($email)) : null,
                'password' => Str::random(40), // inutilisable : connexion par code (mot de passe à définir dans le profil)
                'has_password' => false,
            ])->save();

            $user->assignRole(Role::findOrCreate(User::ROLE_CLIENT, 'web'));

            return $user;
        });
    }
}
