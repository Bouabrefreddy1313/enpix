<?php

use App\Livewire\Forms\RegisterForm;
use App\Support\AuthIntent;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts::auth')] #[Title('Créer un compte')] class extends Component {
    public RegisterForm $form;

    public function mount(): void
    {
        $this->form->start();

        AuthIntent::remember(request()->query('action'), request()->query('property'));
    }

    /** Validation en direct à la sortie d'un champ. */
    public function updated(string $property): void
    {
        if (str_starts_with($property, 'form.')) {
            $this->form->validateField(Str::after($property, 'form.'));
        }
    }

    /**
     * Inscription d'un client (rôle "client"), connexion, puis même redirection que la connexion.
     */
    public function register(): void
    {
        $user = $this->form->register();

        $url = AuthIntent::redirectUrl($user, 'Bienvenue sur '.config('app.name').', '.AuthIntent::firstName($user).' !');

        $this->redirect($url, navigate: false);
    }
}; ?>

<div class="space-y-7">
    <x-auth.heading title="Créer un compte" subtitle="Gratuit, en moins d'une minute" />

    @include('livewire.auth.partials.register-form', ['form' => $form, 'model' => 'form', 'submit' => 'register', 'ids' => 'register'])

    <x-auth.divider />

    <p class="text-center text-[15px] text-muted">
        Déjà un compte ?
        <a href="{{ route('login') }}" wire:navigate class="font-bold text-primary hover:text-primary-hover hover:underline">Se connecter</a>
    </p>
</div>
