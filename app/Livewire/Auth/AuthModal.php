<?php

namespace App\Livewire\Auth;

use App\Livewire\Forms\LoginForm;
use App\Livewire\Forms\RegisterForm;
use App\Models\User;
use App\Support\AuthIntent;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Modal de connexion rapide (onglets Connexion / Inscription), inclus pour les invités dans le layout public.
 *
 * Ouverture (navigateur ou serveur) avec le contexte de l'action demandée :
 *   $dispatch('open-auth-modal', { action: 'chat', property_id: 12 })
 *   $this->dispatch('open-auth-modal', action: 'favorite', property_id: 12);
 *   actions : chat (ouvrir la conversation), favorite (ajouter aux favoris), messages (Mes messages)
 *
 * Rien n'est chargé tant que le modal n'est pas ouvert : le premier appel à open() affiche les formulaires.
 * Après succès : favori → ajouté sans recharger la page ; chat / messages → ouverture de la messagerie.
 * Validation et création du compte partagées avec les pages : LoginForm, RegisterForm (RegisterClient).
 */
class AuthModal extends Component
{
    public LoginForm $login;

    public RegisterForm $register;

    /** Formulaires affichés (le modal a été ouvert au moins une fois). */
    public bool $ready = false;

    public string $tab = 'login';

    #[Locked]
    public ?string $action = null;

    #[Locked]
    public ?int $propertyId = null;

    /**
     * @param  array{action?: string, property_id?: int|string, tab?: string}  $context
     */
    public function open(array $context = []): void
    {
        $intent = AuthIntent::make($context['action'] ?? null, $context['property_id'] ?? null);
        $this->action = $intent['action'] ?? null;
        $this->propertyId = $intent['property'] ?? null;

        // Déjà connecté (connexion faite dans ce modal sans recharger la page) : action immédiate
        if (auth()->check()) {
            $this->complete(auth()->user(), null);

            return;
        }

        if (in_array($context['tab'] ?? null, ['login', 'register'], true)) {
            $this->tab = $context['tab'];
        }

        if (! $this->ready) {
            $this->ready = true;
            $this->login->remember = true;
            $this->register->start();
        }
    }

    /** Validation en direct des champs d'inscription. */
    public function updated(string $property): void
    {
        if (str_starts_with($property, 'register.')) {
            $this->register->validateField(Str::after($property, 'register.'));
        }
    }

    public function signIn(): void
    {
        $user = $this->login->authenticate();

        $this->complete($user, 'Bon retour, '.AuthIntent::firstName($user).' !');
    }

    public function signUp(): void
    {
        $user = $this->register->register();

        $this->complete($user, 'Bienvenue sur '.config('app.name').', '.AuthIntent::firstName($user).' !');
    }

    /** Exécute l'action demandée puis ferme le modal (ou ouvre la messagerie). */
    private function complete(User $user, ?string $welcome): void
    {
        $result = AuthIntent::resolve($user, $this->action ? ['action' => $this->action, 'property' => $this->propertyId] : null);

        if ($result['favorited']) {
            $welcome = trim(($welcome ?? '').' Le bien a été ajouté à vos favoris.');
            $this->dispatch('favorite-toggled', id: $result['favorited'], added: true);
        }

        if ($result['redirect']) {
            if ($welcome) {
                session()->flash('toast', ['message' => $welcome, 'type' => 'success']);
            }

            // Rechargement complet : la messagerie a besoin des scripts temps réel (réservés aux connectés)
            $this->redirect($result['redirect']);

            return;
        }

        if ($welcome) {
            $this->dispatch('toast', message: $welcome, type: 'success');
        }

        $this->dispatch('auth-success');
        $this->dispatch('close-modal', name: 'auth');
        $this->reset('action', 'propertyId');
    }

    public function render()
    {
        return view('livewire.auth.auth-modal');
    }
}
