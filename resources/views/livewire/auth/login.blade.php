<?php

use App\Livewire\Forms\LoginForm;
use App\Support\AuthIntent;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts::auth')] #[Title('Connexion')] class extends Component {
    public LoginForm $form;

    /**
     * ?action=chat&property=12 (bouton « Discuter » d'un invité) : action reprise après la connexion.
     */
    public function mount(): void
    {
        AuthIntent::remember(request()->query('action'), request()->query('property'));
    }

    /**
     * Connexion par e-mail ou téléphone, puis : action en attente > page demandée > accueil (admin → /admin).
     */
    public function login(): void
    {
        $user = $this->form->authenticate();

        $url = AuthIntent::redirectUrl($user, 'Bon retour, '.AuthIntent::firstName($user).' !');

        // Rechargement complet : charge les scripts réservés aux utilisateurs connectés (temps réel, admin)
        $this->redirect($url, navigate: false);
    }
}; ?>

<div class="space-y-7" x-data x-on:auth-failed.window="$el.classList.remove('animate-shake'); void $el.offsetWidth; $el.classList.add('animate-shake')">
    <x-auth.heading title="Bon retour 👋" subtitle="Connectez-vous pour discuter avec nous sur vos logements favoris" />

    @if (config('otp.enabled'))
        <div x-data="{ method: 'otp' }" class="space-y-6">
            <x-auth.method-tabs />

            <div x-show="method === 'otp'">
                <livewire:auth.otp-login />
            </div>

            <div x-show="method === 'password'" x-cloak>
                @include('livewire.auth.partials.login-form', ['model' => 'form', 'submit' => 'login', 'ids' => 'login'])
            </div>
        </div>
    @else
        @include('livewire.auth.partials.login-form', ['model' => 'form', 'submit' => 'login', 'ids' => 'login', 'autofocus' => true])
    @endif

    <x-auth.divider />

    <p class="text-center text-[15px] text-muted">
        Pas encore de compte ?
        <a href="{{ route('register') }}" wire:navigate class="font-bold text-primary hover:text-primary-hover hover:underline">Créer un compte</a>
    </p>
</div>
