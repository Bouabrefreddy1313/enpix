<?php

namespace App\Livewire\Forms;

use App\Actions\Auth\RegisterClient;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

/**
 * Inscription d'un client (page /register et modal de connexion rapide).
 * Règles, messages et création du compte : App\Actions\Auth\RegisterClient (source unique).
 */
class RegisterForm extends Form
{
    /** Clé de session : heure d'affichage du formulaire (anti-robot, non modifiable côté navigateur). */
    public const STARTED_AT_KEY = 'auth.register_started_at';

    /** Champs validés en direct (à la sortie du champ). */
    public const LIVE_FIELDS = ['name', 'phone', 'email', 'password', 'password_confirmation', 'terms', 'seller_type', 'agency_name', 'commune', 'whatsapp'];

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $terms = false;

    /** client (« Je cherche un logement ») ou vendeur (« Je propose un bien »). */
    public string $account_type = 'client';

    // Profil vendeur
    public string $seller_type = 'particulier';

    public string $agency_name = '';

    public string $commune = '';

    public string $whatsapp = '';

    /** Champ piège invisible : doit rester vide. */
    public string $website = '';

    /** Champs déjà vérifiés (bordure verte s'ils sont valides). */
    public array $checked = [];

    /** À appeler à l'affichage du formulaire. */
    public function start(): void
    {
        session()->put(self::STARTED_AT_KEY, now()->timestamp);
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return RegisterClient::rules();
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return RegisterClient::messages();
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return RegisterClient::attributes();
    }

    /**
     * Validation en direct d'un champ ("form.phone" → "phone").
     * Le mot de passe re-vérifie aussi sa confirmation si elle est déjà saisie.
     */
    public function validateField(string $field): void
    {
        if (! in_array($field, self::LIVE_FIELDS, true)) {
            return;
        }

        $this->checked[$field] = true;
        $fields = $field === 'password' && $this->password_confirmation !== '' ? ['password', 'password_confirmation'] : [$field];

        foreach ($fields as $name) {
            $this->resetErrorBag($name);
        }

        foreach ($fields as $name) {
            $this->validateOnly($name);
        }
    }

    /**
     * Crée le compte (rôle "client") et connecte l'utilisateur.
     *
     * @throws ValidationException
     */
    public function register(): User
    {
        RegisterClient::guard(
            $this->website,
            (int) session(self::STARTED_AT_KEY, 0),
            request()->ip(),
            $this->getPropertyName().'.general',
        );

        $data = $this->validate();

        $user = app(RegisterClient::class)->handle($data, request()->ip());

        Auth::login($user, remember: true);
        session()->regenerate();
        session()->forget(self::STARTED_AT_KEY);

        $this->reset();

        return $user;
    }
}
