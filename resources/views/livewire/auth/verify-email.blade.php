<?php

use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts::auth')] #[Title('Vérifiez votre e-mail')] class extends Component {
    /** Délai avant de pouvoir renvoyer le lien (secondes). */
    public const RESEND_DELAY = 60;

    /**
     * Send an email verification notification to the user.
     */
    public function sendVerification(): void
    {
        if (Auth::user()->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);

            return;
        }

        Auth::user()->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
        $this->dispatch('verification-sent');
    }

    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<div class="space-y-7 text-center"
    x-data="{
        left: 0,
        timer: null,
        start() {
            this.left = {{ $this::RESEND_DELAY }};
            clearInterval(this.timer);
            this.timer = setInterval(() => { if (--this.left <= 0) clearInterval(this.timer) }, 1000);
        },
    }"
    x-on:verification-sent.window="start()">
    <div class="auth-stagger space-y-6">
        <div class="relative mx-auto flex size-24 items-center justify-center">
            <span class="absolute inset-0 animate-ping rounded-full bg-primary/15 [animation-duration:2.4s]" aria-hidden="true"></span>
            <span class="relative flex size-24 animate-envelope items-center justify-center rounded-full bg-primary-light text-primary">
                @icon('envelope', 'outline', 'size-11')
            </span>
        </div>

        <div class="space-y-2">
            <h1 class="text-2xl font-extrabold text-navy">Vérifiez votre adresse e-mail</h1>
            <p class="text-[15px] leading-relaxed text-muted">
                Cliquez sur le lien que nous avons envoyé à
                <strong class="font-semibold break-all text-navy">{{ auth()->user()->email }}</strong>
                pour confirmer votre compte.
            </p>
        </div>

        @if (session('status') == 'verification-link-sent')
            <x-auth.alert type="success" message="Un nouveau lien de vérification vient de vous être envoyé." class="text-left" />
        @endif

        <div class="space-y-3">
            <button type="button" wire:click="sendVerification" x-bind:disabled="left > 0" wire:loading.attr="disabled" wire:target="sendVerification"
                class="press flex h-[52px] w-full items-center justify-center gap-2 rounded-xl bg-primary px-5 text-[15px] font-bold text-white shadow-lg shadow-primary/25 hover:bg-primary-hover focus-visible:ring-4 focus-visible:ring-primary/30 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60">
                @icon('arrow-path', 'outline', 'size-5')
                <span x-show="left > 0" x-cloak>Renvoyer dans <span x-text="left" class="tabular-nums"></span> s</span>
                <span x-show="left <= 0">Renvoyer l'e-mail de vérification</span>
            </button>

            <button type="button" wire:click="logout" class="text-sm font-semibold text-muted hover:text-primary hover:underline">
                Se déconnecter
            </button>
        </div>
    </div>
</div>
