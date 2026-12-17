<?php

namespace App\Livewire\Pages;

use App\Models\User;
use App\Services\AccountService;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * /profil — espace client : informations, avatar, favoris, conversations, déconnexion, suppression.
 */
#[Layout('layouts::app-mobile')]
#[Title('Mon profil')]
class Profile extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public ?TemporaryUploadedFile $avatar = null;

    /** Confirmation de la suppression du compte. */
    public string $deletePassword = '';

    public function mount(): void
    {
        $user = auth()->user();
        $this->authorize('update', $user);

        $this->fill([
            'name' => $user->name,
            'phone' => PhoneNumber::national($user->phone),
            'email' => $user->email,
        ]);
    }

    /* ======================== Informations ======================== */

    public function save(): void
    {
        $user = auth()->user();
        $this->authorize('update', $user);

        $data = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail) use ($user) {
                $phone = PhoneNumber::normalize((string) $value);
                if ($phone === null) {
                    $fail('Numéro invalide : 10 chiffres, par exemple 07 08 12 34 56.');
                } elseif (User::query()->where('phone', $phone)->whereKeyNot($user->id)->exists()) {
                    $fail('Ce numéro est déjà associé à un autre compte.');
                }
            }],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
        ], [], ['name' => 'nom', 'phone' => 'téléphone', 'email' => 'e-mail']);

        $user->fill([
            'name' => trim($data['name']),
            'phone' => PhoneNumber::normalize($data['phone']),
            'email' => $data['email'],
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();
        $this->phone = PhoneNumber::national($user->phone);

        $this->dispatch('toast', message: 'Vos informations ont été enregistrées.');
    }

    /* ======================== Avatar ======================== */

    /** Envoi immédiat dès la sélection du fichier. */
    public function updatedAvatar(): void
    {
        $account = app(AccountService::class);
        $this->authorize('update', auth()->user());

        $this->validate([
            // mimetypes = type réel détecté dans le contenu (pas l'extension envoyée)
            'avatar' => ['bail', 'required', 'file', 'max:5120', 'extensions:jpg,jpeg,png,webp', \App\Rules\RealFileType::images(), 'dimensions:min_width=64,min_height=64'],
        ], [
            'avatar.mimetypes' => 'Choisissez une image JPG, PNG ou WebP.',
            'avatar.extensions' => 'Choisissez une image JPG, PNG ou WebP.',
            'avatar.max' => 'Image trop lourde (5 Mo maximum).',
            'avatar.dimensions' => 'Image trop petite (64 × 64 px minimum).',
        ]);

        $account->updateAvatar(auth()->user(), $this->avatar);
        $this->avatar = null;

        $this->dispatch('toast', message: 'Photo de profil mise à jour.');
    }

    public function removeAvatar(AccountService $account): void
    {
        $this->authorize('update', auth()->user());
        $account->removeAvatar(auth()->user());
    }

    /* ======================== Résumés ======================== */

    #[Computed]
    public function favorites(): Collection
    {
        return auth()->user()->favorites()
            ->published()
            ->forCards()
            ->latest('favorites.created_at')
            ->take(4)
            ->get();
    }

    #[Computed]
    public function stats(): array
    {
        $user = auth()->user();

        return [
            'favorites' => $user->favorites()->count(),
            'conversations' => $user->conversations()->count(),
            'unread' => (int) $user->conversations()->sum('client_unread_count'),
        ];
    }

    /* ======================== Compte ======================== */

    public function deleteAccount(AccountService $account): void
    {
        $user = auth()->user();
        $this->authorize('delete', $user);

        $this->validate(
            ['deletePassword' => ['required', 'string', 'current_password']],
            ['deletePassword.current_password' => 'Mot de passe incorrect.'],
            ['deletePassword' => 'mot de passe'],
        );

        Auth::logout();
        $account->delete($user);

        session()->invalidate();
        session()->regenerateToken();
        session()->flash('toast', ['message' => 'Votre compte a été supprimé. À bientôt !', 'type' => 'info']);

        $this->redirect(route('home'));
    }

    public function render()
    {
        return view('livewire.pages.profile', ['user' => auth()->user()]);
    }
}
