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

    /** Profil vendeur (vendeurs uniquement). */
    public string $sellerType = 'particulier';

    public string $agencyName = '';

    public string $sellerCommune = '';

    public string $whatsapp = '';

    /** Confirmation de la suppression du compte. */
    public string $deletePassword = '';

    public function mount(): void
    {
        $user = auth()->user();
        $this->authorize('update', $user);

        if ($profile = $user->sellerProfile) {
            $this->fill([
                'sellerType' => $profile->type->value,
                'agencyName' => (string) $profile->agency_name,
                'sellerCommune' => (string) $profile->commune,
                'whatsapp' => PhoneNumber::national($profile->whatsapp),
            ]);
        }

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
            'conversations' => \App\Models\Conversation::query()->forClient($user)->count(),
            'unread' => (int) \App\Models\Conversation::query()->forClient($user)->sum('client_unread_count'),
        ];
    }

    /* ======================== Profil vendeur ======================== */

    public function saveSeller(): void
    {
        $user = auth()->user();
        abort_unless($user->isSeller(), 403);

        $data = $this->validate([
            'sellerType' => \App\Actions\Auth\RegisterClient::sellerRules()['seller_type'],
            'agencyName' => ['nullable', 'required_if:sellerType,agence', 'string', 'max:150'],
            'sellerCommune' => \App\Actions\Auth\RegisterClient::sellerRules()['commune'],
            'whatsapp' => \App\Actions\Auth\RegisterClient::sellerRules()['whatsapp'],
        ], ['agencyName.required_if' => 'Indiquez le nom de votre agence.'], [
            'sellerType' => 'type de vendeur', 'agencyName' => 'nom de l\'agence', 'sellerCommune' => 'commune', 'whatsapp' => 'numéro WhatsApp',
        ]);

        \App\Actions\Auth\RegisterClient::saveSellerProfile($user, [
            'seller_type' => $data['sellerType'],
            'agency_name' => $data['agencyName'] ?? null,
            'commune' => $data['sellerCommune'],
            'whatsapp' => $data['whatsapp'],
        ]);

        $this->dispatch('toast', message: 'Profil vendeur enregistré.');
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
