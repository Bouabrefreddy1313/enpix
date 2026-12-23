<?php

namespace App\Livewire\Forms;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

/**
 * Connexion par e-mail OU numéro de téléphone (page /login et modal de connexion rapide).
 * L'erreur générale (identifiants incorrects, trop de tentatives) est rangée sous la clé "{form}.general".
 */
class LoginForm extends Form
{
    /** Tentatives autorisées avant blocage temporaire (par identifiant et adresse IP). */
    public const MAX_ATTEMPTS = 5;

    public string $identifier = '';

    public string $password = '';

    public bool $remember = false;

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'identifier' => 'e-mail ou numéro de téléphone',
            'password' => 'mot de passe',
        ];
    }

    /**
     * Vérifie les identifiants et ouvre la session.
     *
     * @throws ValidationException
     */
    public function authenticate(): User
    {
        $this->validate();

        $credentials = $this->credentials();

        $this->ensureIsNotRateLimited();

        // « Rester connecté » : même durée que la connexion par code (config/otp.php, 90 jours)
        $guard = Auth::guard('web');
        if (method_exists($guard, 'setRememberDuration')) {
            $guard->setRememberDuration((int) config('otp.remember_days', 90) * 24 * 60);
        }

        if (! Auth::attempt($credentials + ['password' => $this->password], $this->remember)) {
            RateLimiter::hit($this->throttleKey());

            $this->fail(__('auth.failed'));
        }

        RateLimiter::clear($this->throttleKey());
        Session::regenerate();

        $this->reset('password');

        return Auth::user();
    }

    /**
     * E-mail ou téléphone ? Détection automatique et recherche dans la bonne colonne.
     *
     * @return array{email: string}|array{phone: string}
     */
    protected function credentials(): array
    {
        $value = trim($this->identifier);

        if (str_contains($value, '@')) {
            if (filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return ['email' => Str::lower($value)];
            }
        } elseif (PhoneNumber::looksLikePhone($value) && ($phone = PhoneNumber::normalize($value))) {
            return ['phone' => $phone];
        }

        throw ValidationException::withMessages([
            $this->key('identifier') => str_contains($value, '@')
                ? 'Cette adresse e-mail n\'est pas valide.'
                : 'Numéro invalide : 10 chiffres, par exemple 07 08 12 34 56.',
        ]);
    }

    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        $this->fail(__('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]));
    }

    /** Erreur générale (alerte en haut du formulaire) + secousse de la carte. */
    protected function fail(string $message): never
    {
        $this->getComponent()->dispatch('auth-failed');

        throw ValidationException::withMessages([$this->key('general') => $message]);
    }

    protected function throttleKey(): string
    {
        $identifier = PhoneNumber::normalize($this->identifier) ?? Str::lower(trim($this->identifier));

        return Str::transliterate('login|'.$identifier.'|'.request()->ip());
    }

    protected function key(string $field): string
    {
        return $this->getPropertyName().'.'.$field;
    }
}
