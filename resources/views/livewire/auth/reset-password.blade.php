<?php

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts::auth')] #[Title('Nouveau mot de passe')] class extends Component {
    #[Locked]
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = request()->string('email');
    }

    /**
     * Enregistre le nouveau mot de passe (même logique que le starter kit), puis retour à la connexion.
     */
    public function resetPassword(): void
    {
        $this->validate([
            'token' => ['required'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ], [
            'password.regex' => 'Le mot de passe doit contenir au moins une majuscule.',
            'password.confirmed' => 'Les mots de passe ne correspondent pas.',
        ], ['email' => 'adresse e-mail', 'password' => 'mot de passe']);

        $status = Password::reset(
            $this->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) {
                $user->forceFill([
                    'password' => Hash::make($this->password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status != Password::PasswordReset) {
            $this->addError('email', __($status));

            return;
        }

        Session::flash('status', __($status).' Vous pouvez vous connecter.');

        $this->redirectRoute('login', navigate: true);
    }
}; ?>

<div class="space-y-7">
    <x-auth.heading title="Nouveau mot de passe" subtitle="Choisissez un mot de passe que vous n'utilisez pas ailleurs." />

    <form wire:submit="resetPassword" class="auth-stagger space-y-4" novalidate>
        <x-auth.field name="email" id="reset-email" label="E-mail" icon="envelope" type="email"
            wire:model="email" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" required />

        <x-auth.field name="password" id="reset-password" label="Nouveau mot de passe" icon="lock-closed" type="password" strength
            wire:model="password" autocomplete="new-password" placeholder="8 caractères minimum" required autofocus />

        <x-auth.field name="password_confirmation" id="reset-password-confirmation" label="Confirmer le mot de passe" icon="lock-closed" type="password"
            confirms="reset-password" wire:model="password_confirmation" autocomplete="new-password" placeholder="Retapez le mot de passe" required />

        <x-auth.submit target="resetPassword" loading="Enregistrement…">Enregistrer le mot de passe</x-auth.submit>
    </form>
</div>
