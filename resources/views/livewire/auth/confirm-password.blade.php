<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts::auth')] #[Title('Confirmer le mot de passe')] class extends Component {
    public string $password = '';

    /**
     * Confirm the current user's password.
     */
    public function confirmPassword(): void
    {
        $this->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard('web')->validate([
            'email' => Auth::user()->email,
            'password' => $this->password,
        ])) {
            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }

        session(['auth.password_confirmed_at' => time()]);

        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div class="space-y-7">
    <x-auth.heading title="Zone sécurisée" subtitle="Par sécurité, confirmez votre mot de passe avant de continuer." />

    <form wire:submit="confirmPassword" class="auth-stagger space-y-4" novalidate>
        <x-auth.alert :message="session('status')" type="success" />

        <x-auth.field name="password" id="confirm-password" label="Mot de passe" icon="lock-closed" type="password"
            wire:model="password" autocomplete="current-password" placeholder="Votre mot de passe" required autofocus />

        <x-auth.submit target="confirmPassword" loading="Vérification…">Confirmer</x-auth.submit>
    </form>
</div>
