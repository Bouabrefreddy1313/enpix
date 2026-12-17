<?php

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts::auth')] #[Title('Mot de passe oublié')] class extends Component {
    /** Délai avant de pouvoir renvoyer le lien (secondes). */
    public const RESEND_DELAY = 60;

    public string $email = '';

    /** Écran de succès affiché après l'envoi. */
    #[Locked]
    public bool $sent = false;

    /**
     * Envoie le lien de réinitialisation. Le message est le même que le compte existe ou non
     * (on ne révèle pas quelles adresses sont inscrites).
     */
    public function sendPasswordResetLink(): void
    {
        $this->validate(['email' => ['required', 'string', 'email', 'max:255']], [], ['email' => 'adresse e-mail']);

        $key = 'password-reset:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw ValidationException::withMessages([
                'email' => 'Trop de demandes. Réessayez dans '.ceil(RateLimiter::availableIn($key) / 60).' min.',
            ]);
        }

        RateLimiter::hit($key, 3600);

        $this->email = Str::lower(trim($this->email));
        Password::sendResetLink(['email' => $this->email]);

        $this->sent = true;
        $this->dispatch('reset-link-sent');
    }

    /** Bouton « Renvoyer » (désactivé 60 s côté navigateur, limité côté serveur). */
    public function resend(): void
    {
        if (! $this->sent) {
            return;
        }

        $this->sendPasswordResetLink();
        $this->dispatch('toast', message: 'Un nouveau lien vous a été envoyé.', type: 'success');
    }

    /** Corriger l'adresse saisie. */
    public function edit(): void
    {
        $this->sent = false;
    }
}; ?>

<div>
    @if (! $sent)
        <div class="space-y-7" wire:key="forgot-form">
            <x-auth.heading title="Mot de passe oublié ?" subtitle="Saisissez votre adresse e-mail : nous vous envoyons un lien pour en choisir un nouveau." />

            <form wire:submit="sendPasswordResetLink" class="auth-stagger space-y-4" novalidate>
                <x-auth.field name="email" id="forgot-email" label="E-mail" icon="envelope" type="email"
                    wire:model="email" inputmode="email" autocomplete="email" autocapitalize="none" spellcheck="false"
                    placeholder="vous@exemple.com" required autofocus />

                <x-auth.submit target="sendPasswordResetLink" loading="Envoi…">Envoyer le lien</x-auth.submit>
            </form>

            <p class="text-center text-[15px] text-muted">
                <a href="{{ route('login') }}" wire:navigate class="inline-flex items-center gap-1.5 font-bold text-primary hover:text-primary-hover hover:underline">
                    @icon('arrow-left', 'outline', 'size-4') Retour à la connexion
                </a>
            </p>
        </div>
    @else
        {{-- Écran de succès --}}
        <div class="space-y-7 text-center" wire:key="forgot-sent"
            x-data="{
                left: {{ $this::RESEND_DELAY }},
                timer: null,
                start() {
                    this.left = {{ $this::RESEND_DELAY }};
                    clearInterval(this.timer);
                    this.timer = setInterval(() => { if (--this.left <= 0) clearInterval(this.timer) }, 1000);
                },
            }"
            x-init="start()"
            x-on:reset-link-sent.window="start()">
            <div class="auth-stagger space-y-6">
                <div class="relative mx-auto flex size-24 items-center justify-center">
                    <span class="absolute inset-0 animate-ping rounded-full bg-primary/15 [animation-duration:2.4s]" aria-hidden="true"></span>
                    <span class="relative flex size-24 animate-envelope items-center justify-center rounded-full bg-primary-light text-primary">
                        @icon('envelope-open', 'outline', 'size-11')
                    </span>
                </div>

                <div class="space-y-2" role="status">
                    <h1 class="text-2xl font-extrabold text-navy">Vérifiez vos e-mails</h1>
                    <p class="text-[15px] leading-relaxed text-muted">
                        Un lien vous a été envoyé à <strong class="font-semibold break-all text-navy">{{ $email }}</strong>.
                        Pensez à regarder dans les courriers indésirables.
                    </p>
                </div>

                <div class="space-y-3">
                    <button type="button" wire:click="resend" x-bind:disabled="left > 0" wire:loading.attr="disabled" wire:target="resend"
                        class="press flex h-[52px] w-full items-center justify-center gap-2 rounded-xl border border-line bg-white px-5 text-[15px] font-bold text-navy hover:border-primary hover:text-primary focus-visible:ring-4 focus-visible:ring-primary/15 focus-visible:outline-none disabled:cursor-not-allowed disabled:border-line disabled:text-muted">
                        @icon('arrow-path', 'outline', 'size-5')
                        <span x-show="left > 0">Renvoyer dans <span x-text="left" class="tabular-nums">{{ $this::RESEND_DELAY }}</span> s</span>
                        <span x-show="left <= 0" x-cloak>Renvoyer le lien</span>
                    </button>

                    <button type="button" wire:click="edit" class="text-sm font-semibold text-muted hover:text-primary hover:underline">
                        Modifier l'adresse e-mail
                    </button>
                </div>
            </div>

            <a href="{{ route('login') }}" wire:navigate class="inline-flex items-center gap-1.5 text-[15px] font-bold text-primary hover:text-primary-hover hover:underline">
                @icon('arrow-left', 'outline', 'size-4') Retour à la connexion
            </a>
        </div>
    @endif
</div>
