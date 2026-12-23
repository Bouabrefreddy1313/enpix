<?php

use App\Livewire\Forms\RegisterForm;
use App\Models\User;
use App\Support\AuthIntent;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts::auth')] #[Title('Créer un compte')] class extends Component {
    public RegisterForm $form;

    /** Étape 1 franchie : le type de compte est choisi. */
    public bool $chosen = false;

    public function mount(): void
    {
        $this->form->start();

        AuthIntent::remember(request()->query('action'), request()->query('property'));

        // Lien direct « Publier mon logement à louer » (?type=vendeur) ; un invité qui voulait discuter reste client
        if (request()->query('type') === User::ROLE_SELLER && ! session()->has(AuthIntent::SESSION_KEY)) {
            $this->choose(User::ROLE_SELLER);
        } elseif (session()->has(AuthIntent::SESSION_KEY)) {
            $this->choose(User::ROLE_CLIENT);
        }
    }

    /** Étape 1 : « Je cherche un logement » (client) ou « Je mets un logement en location » (vendeur). */
    public function choose(string $type): void
    {
        $this->form->account_type = $type === User::ROLE_SELLER ? User::ROLE_SELLER : User::ROLE_CLIENT;
        $this->chosen = true;
    }

    public function back(): void
    {
        $this->chosen = false;
        $this->resetErrorBag();
    }

    /** Validation en direct à la sortie d'un champ. */
    public function updated(string $property): void
    {
        if (str_starts_with($property, 'form.')) {
            $this->form->validateField(Str::after($property, 'form.'));
        }
    }

    /**
     * Inscription (rôle client ou vendeur), connexion, puis redirection selon le rôle
     * (vendeur → /vendeur ; client → page demandée ou accueil).
     */
    public function register(): void
    {
        $isSeller = $this->form->account_type === User::ROLE_SELLER;
        $user = $this->form->register();

        $url = AuthIntent::redirectUrl($user, 'Bienvenue sur '.config('app.name').', '.AuthIntent::firstName($user).' !'
            .($isSeller ? ' Publiez votre premier bien.' : ''));

        $this->redirect($url, navigate: false);
    }
}; ?>

<div class="space-y-7" x-data="{ method: @js(! config('otp.enabled') || request()->query('type') === 'vendeur' || $chosen && $form->account_type === 'vendeur' ? 'password' : 'otp') }">
    @if (config('otp.enabled'))
    <x-auth.method-tabs second="Avec e-mail" />

    {{-- Inscription rapide par code (compte client) --}}
    <div x-show="method === 'otp'" class="space-y-6">
        <div class="space-y-1 text-center">
            <h2 class="text-2xl font-extrabold text-navy">Créer un compte</h2>
            <p class="text-[15px] text-muted">Avec votre numéro : un code, votre nom, c'est fait.</p>
        </div>
        <livewire:auth.otp-login />
        <p class="text-center text-sm text-muted">Vous voulez mettre un logement en location ?
            <button type="button" x-on:click="method = 'password'; $wire.choose('vendeur')" class="font-bold text-primary hover:underline">Inscription vendeur</button></p>
    </div>
    @endif

    <div x-show="method === 'password'" x-cloak class="space-y-7">
    @if (! $chosen)
        {{-- ======================= Étape 1 : type de compte ======================= --}}
        <div wire:key="register-choice" class="space-y-7">
            <x-auth.heading title="Créer un compte" subtitle="Gratuit, en moins d'une minute. Que souhaitez-vous faire ?" />

            <div class="auth-stagger grid gap-3" role="list">
                @foreach ([
                    ['type' => 'client', 'icon' => 'magnifying-glass', 'title' => 'Je cherche un logement', 'text' => 'Trouver mon logement : enregistrez vos favoris, recevez des alertes et discutez avec nous.'],
                    ['type' => 'vendeur', 'icon' => 'home-modern', 'title' => 'Je mets un logement en location', 'text' => 'Publier mon logement à louer : nous vérifions chaque annonce avant publication.'],
                ] as $choice)
                    <button type="button" wire:click="choose('{{ $choice['type'] }}')" role="listitem"
                        class="press group relative flex w-full items-center gap-4 overflow-hidden rounded-2xl border-2 border-line bg-white p-4 text-left transition duration-300 hover:-translate-y-0.5 hover:border-primary hover:shadow-lg hover:shadow-primary/10 focus-visible:border-primary focus-visible:ring-4 focus-visible:ring-primary/15 focus-visible:outline-none sm:p-5">
                        <span class="absolute -top-8 -right-8 size-28 rounded-full bg-primary-light opacity-0 transition duration-500 group-hover:scale-125 group-hover:opacity-100" aria-hidden="true"></span>
                        <span class="relative flex size-14 shrink-0 items-center justify-center rounded-2xl bg-primary-light text-primary transition duration-300 group-hover:rotate-[-6deg] group-hover:bg-primary group-hover:text-white">
                            @icon($choice['icon'], 'outline', 'size-7')
                        </span>
                        <span class="relative min-w-0 flex-1">
                            <span class="block text-base font-extrabold text-navy">{{ $choice['title'] }}</span>
                            <span class="mt-0.5 block text-sm leading-snug text-muted">{{ $choice['text'] }}</span>
                        </span>
                        <span class="relative text-slate-300 transition group-hover:translate-x-1 group-hover:text-primary" aria-hidden="true">
                            @icon('arrow-right', 'outline', 'size-5')
                        </span>
                    </button>
                @endforeach
            </div>
        </div>
    @else
        {{-- ======================= Étape 2 : formulaire ======================= --}}
        <div wire:key="register-form-{{ $form->account_type }}" class="space-y-7">
            <div class="space-y-3">
                <button type="button" wire:click="back" class="inline-flex items-center gap-1.5 rounded-lg text-sm font-semibold text-muted hover:text-primary">
                    @icon('arrow-left', 'mini', 'size-4') Changer de type de compte
                </button>
                <x-auth.heading
                    :title="$form->account_type === 'vendeur' ? 'Publier mon logement à louer' : 'Créer un compte'"
                    :subtitle="$form->account_type === 'vendeur' ? 'Vos annonces sont vérifiées par notre équipe avant publication.' : 'Gratuit, en moins d\'une minute'" />
            </div>

            @include('livewire.auth.partials.register-form', [
                'form' => $form,
                'model' => 'form',
                'submit' => 'register',
                'ids' => 'register',
                'cta' => $form->account_type === 'vendeur' ? 'Créer mon espace vendeur' : 'Créer mon compte',
            ])
        </div>
    @endif
    </div>

    <x-auth.divider />

    <p class="text-center text-[15px] text-muted">
        Déjà un compte ?
        <a href="{{ route('login') }}" wire:navigate class="font-bold text-primary hover:text-primary-hover hover:underline">Se connecter</a>
    </p>
</div>
