<?php

namespace App\Livewire\Auth;

use App\Actions\Auth\OtpSignIn;
use App\Models\User;
use App\Services\Otp\OtpService;
use App\Support\AuthIntent;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Connexion SANS mot de passe : numéro → code à 6 chiffres (SMS ou WhatsApp) → connexion, ou création
 * du compte client (« Comment vous appelez-vous ? »). Utilisé sur /login, /register et dans le modal.
 *
 *   <livewire:auth.otp-login />                                      page (action mémorisée en session)
 *   <livewire:auth.otp-login mode="modal" :action="…" :property-id="…" />
 */
class OtpLogin extends Component
{
    /** phone | code | name */
    public string $step = 'phone';

    public string $phone = '';

    public string $channel = 'sms';

    public string $code = '';

    public string $name = '';

    public string $email = '';

    public bool $remember = true;

    /** Champ piège invisible (robots). */
    public string $website = '';

    #[Locked]
    public int $startedAt = 0;

    /** Horodatage du dernier envoi (compte à rebours « Renvoyer le code »). */
    #[Locked]
    public int $sentAt = 0;

    #[Locked]
    public string $e164 = '';

    #[Locked]
    public string $mode = 'page';

    #[Locked]
    public ?string $action = null;

    #[Locked]
    public ?int $propertyId = null;

    public function mount(string $mode = 'page', ?string $action = null, ?int $propertyId = null): void
    {
        abort_unless(config('otp.enabled'), 404);

        $this->mode = $mode === 'modal' ? 'modal' : 'page';
        $this->action = $action;
        $this->propertyId = $propertyId;
        $this->startedAt = now()->timestamp;
        $this->channel = 'sms';
    }

    public function channels(): array
    {
        return app(OtpService::class)->channels();
    }

    /** Étape 1 : « Recevoir mon code ». */
    public function sendCode(OtpService $otp): void
    {
        abort_unless(config('otp.enabled'), 404);

        $e164 = PhoneNumber::normalize($this->phone, mobileOnly: true);

        if ($e164 === null) {
            throw ValidationException::withMessages(['phone' => 'Numéro invalide : 10 chiffres commençant par 01, 05 ou 07.']);
        }

        $this->guardAgainstBots();

        $otp->request($e164, $this->channel, request()->ip(), OtpService::LOGIN);

        $this->e164 = $e164;
        $this->sentAt = now()->timestamp;
        $this->step = 'code';
        $this->code = '';
        $this->resetErrorBag();
        $this->dispatch('otp-sent');
    }

    /** « Renvoyer le code » (après 60 s), éventuellement par un autre canal. */
    public function resend(OtpService $otp, ?string $channel = null): void
    {
        if (now()->timestamp - $this->sentAt < (int) config('otp.resend_seconds')) {
            return;
        }

        if ($channel) {
            $this->channel = $channel;
        }

        $this->phone = PhoneNumber::national($this->e164);
        $this->sendCode($otp);
        $this->dispatch('toast', message: 'Nouveau code envoyé'.($this->channel === 'whatsapp' ? ' sur WhatsApp.' : ' par SMS.'), type: 'success');
    }

    public function changePhone(): void
    {
        $this->reset('code', 'sentAt');
        $this->step = 'phone';
        $this->resetErrorBag();
    }

    /** Étape 2 : vérification du code. */
    public function verify(OtpService $otp, OtpSignIn $signIn): void
    {
        $this->code = preg_replace('/\D/', '', $this->code);

        if ($this->e164 === '') {
            $this->changePhone();

            return;
        }

        try {
            $otp->verify($this->e164, $this->code, OtpService::LOGIN);
        } catch (ValidationException $e) {
            $this->code = '';
            $this->dispatch('otp-failed');

            throw $e;
        }

        $user = User::query()->where('phone', $this->e164)->first();

        if ($user) {
            $this->complete($signIn->login($user, $this->remember), 'Bon retour, '.AuthIntent::firstName($user).' !');

            return;
        }

        OtpSignIn::rememberVerified($this->e164);
        $this->step = 'name';
    }

    /** Étape 3 (nouveau numéro) : création du compte client. */
    public function createAccount(OtpSignIn $signIn): void
    {
        $phone = OtpSignIn::verifiedPhone();

        if ($phone === null || $phone !== $this->e164) {
            $this->changePhone();
            $this->addError('phone', 'Votre code a expiré. Recevez un nouveau code.');

            return;
        }

        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:255', function ($attribute, $value, $fail) {
                if (filled($value) && User::query()->where('email', mb_strtolower(trim($value)))->exists()) {
                    $fail('Cette adresse e-mail est déjà utilisée.');
                }
            }],
        ], [], ['name' => 'nom', 'email' => 'e-mail']);

        // Le numéro a pu être pris entre-temps : connexion au compte existant
        $user = User::query()->where('phone', $phone)->first()
            ?? $signIn->register($phone, $this->name, $this->email ?: null);

        $this->complete($signIn->login($user, $this->remember), 'Bienvenue sur '.config('app.name').', '.AuthIntent::firstName($user).' !');
    }

    /** Honeypot + délai minimal : les robots qui consomment les SMS sont refusés (message vague). */
    private function guardAgainstBots(): void
    {
        if ($this->website !== '' || (now()->timestamp - $this->startedAt) < (int) config('otp.min_fill_seconds')) {
            RateLimiter::hit('otp:ip:'.request()->ip(), (int) config('otp.limits.per_ip_minutes') * 60);

            throw ValidationException::withMessages(['phone' => 'Envoi impossible pour le moment. Réessayez dans un instant.']);
        }
    }

    /** Après connexion : action en attente (chat, favori…) > page demandée > accueil. */
    private function complete(User $user, string $welcome): void
    {
        if ($this->mode === 'page') {
            $this->redirect(AuthIntent::redirectUrl($user, $welcome), navigate: false);

            return;
        }

        $result = AuthIntent::resolve($user, $this->action ? AuthIntent::make($this->action, $this->propertyId) : null);

        if ($result['favorited']) {
            $welcome .= ' Le logement a été ajouté à vos favoris.';
            $this->dispatch('favorite-toggled', id: $result['favorited'], added: true);
        }

        if ($result['redirect']) {
            session()->flash('toast', ['message' => $welcome, 'type' => 'success']);
            $this->redirect($result['redirect']);

            return;
        }

        $this->dispatch('toast', message: $welcome, type: 'success');
        $this->dispatch('auth-success');
        $this->dispatch('close-modal', name: 'auth');
    }

    public function render()
    {
        return view('livewire.auth.otp-login', [
            'resendIn' => max(0, (int) config('otp.resend_seconds') - (now()->timestamp - $this->sentAt)),
            'display' => PhoneNumber::format($this->e164),
        ]);
    }
}
