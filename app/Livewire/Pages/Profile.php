<?php

namespace App\Livewire\Pages;

use App\Models\Property;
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
    use \App\Livewire\Concerns\HandlesFavorites, WithFileUploads;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public ?TemporaryUploadedFile $avatar = null;

    /** Profil vendeur (vendeurs uniquement). */
    public string $sellerType = 'particulier';

    public string $agencyName = '';

    public string $sellerCommune = '';

    public string $whatsapp = '';

    /** Préférences de notification (voir User::NOTIFICATION_DEFAULTS). */
    public bool $notifyMessages = true;

    public bool $notifyFollowed = true;

    public bool $notifyZones = true;

    /** @var list<string> communes surveillées */
    public array $alertCommunes = [];

    /** Confirmation de la suppression du compte (mot de passe, ou « SUPPRIMER » pour un compte sans mot de passe). */
    public string $deletePassword = '';

    /** Changement de numéro vérifié par code : '' | 'code'. */
    public string $phoneStep = '';

    public string $newPhone = '';

    public string $phoneCode = '';

    /** Mot de passe facultatif (comptes créés par code) ou nouveau mot de passe. */
    public string $newPassword = '';

    public string $newPassword_confirmation = '';

    public function mount(): void
    {
        $user = auth()->user();
        $this->authorize('update', $user);

        $prefs = $user->notificationPreferences();
        $this->fill([
            'notifyMessages' => (bool) $prefs['messages'],
            'notifyFollowed' => (bool) $prefs['followed'],
            'notifyZones' => (bool) $prefs['zones'],
            'alertCommunes' => array_values((array) $prefs['communes']),
        ]);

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

    #[Computed]
    public function recentlyViewed(): Collection
    {
        return app(\App\Services\RecentlyViewed::class)->properties(auth()->user(), null, 10);
    }

    /* ======================== Informations ======================== */

    public function save(): void
    {
        $user = auth()->user();
        $this->authorize('update', $user);

        // Connexion par code activée : le numéro se change avec vérification (requestPhoneCode / confirmPhone) ;
        // sinon il se modifie directement ici
        $otp = (bool) config('otp.enabled');

        $data = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => $otp ? ['nullable'] : ['required', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail) use ($user) {
                $phone = PhoneNumber::normalize((string) $value);
                if ($phone === null) {
                    $fail('Numéro invalide : 10 chiffres, par exemple 07 08 12 34 56.');
                } elseif (User::query()->where('phone', $phone)->whereKeyNot($user->id)->exists()) {
                    $fail('Ce numéro est déjà associé à un autre compte.');
                }
            }],
            'email' => [$user->has_password ? 'required' : 'nullable', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
        ], [], ['name' => 'nom', 'phone' => 'téléphone', 'email' => 'e-mail']);

        $user->fill([
            'name' => trim($data['name']),
            'email' => filled($data['email']) ? $data['email'] : null,
        ]);

        if (! $otp) {
            $user->phone = PhoneNumber::normalize($data['phone']);
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();
        $this->phone = PhoneNumber::national($user->phone);

        $this->dispatch('toast', message: 'Vos informations ont été enregistrées.');
    }

    /* ======================== Numéro (vérifié par code) ======================== */

    public function startPhoneChange(): void
    {
        $this->reset('newPhone', 'phoneCode');
        $this->phoneStep = 'new';
        $this->resetErrorBag();
    }

    public function cancelPhoneChange(): void
    {
        $this->reset('phoneStep', 'newPhone', 'phoneCode');
        $this->resetErrorBag();
    }

    /** Envoie un code au NOUVEAU numéro (même limites que la connexion). */
    public function requestPhoneCode(\App\Services\Otp\OtpService $otp): void
    {
        abort_unless(config('otp.enabled'), 404);

        $user = auth()->user();
        $this->authorize('update', $user);

        $phone = PhoneNumber::normalize($this->newPhone, mobileOnly: true);

        if ($phone === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['newPhone' => 'Numéro invalide : 10 chiffres commençant par 01, 05 ou 07.']);
        }
        if ($phone === $user->phone) {
            throw \Illuminate\Validation\ValidationException::withMessages(['newPhone' => 'C\'est déjà votre numéro.']);
        }
        if (User::query()->where('phone', $phone)->whereKeyNot($user->id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['newPhone' => 'Ce numéro est déjà associé à un autre compte.']);
        }

        try {
            $otp->request($phone, 'sms', request()->ip(), \App\Services\Otp\OtpService::VERIFY_PHONE, $user);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(['newPhone' => $e->errors()['phone'][0] ?? 'Envoi impossible.']);
        }

        $this->phoneStep = 'code';
        $this->phoneCode = '';
    }

    public function confirmPhone(\App\Services\Otp\OtpService $otp): void
    {
        $user = auth()->user();
        $this->authorize('update', $user);

        $phone = PhoneNumber::normalize($this->newPhone, mobileOnly: true);

        try {
            $otp->verify((string) $phone, preg_replace('/\D/', '', $this->phoneCode), \App\Services\Otp\OtpService::VERIFY_PHONE, $user);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->phoneCode = '';
            throw \Illuminate\Validation\ValidationException::withMessages(['phoneCode' => $e->errors()['code'][0] ?? 'Code incorrect.']);
        }

        if (User::query()->where('phone', $phone)->whereKeyNot($user->id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['newPhone' => 'Ce numéro est déjà associé à un autre compte.']);
        }

        $user->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();
        $this->phone = PhoneNumber::national($phone);
        $this->cancelPhoneChange();

        $this->dispatch('toast', message: 'Votre numéro a été vérifié et enregistré.', type: 'success');
    }

    /* ======================== Mot de passe (facultatif) ======================== */

    /** Compte créé par code : définir un mot de passe (connexion classique possible ensuite). */
    public function setPassword(): void
    {
        $user = auth()->user();
        $this->authorize('update', $user);
        abort_if($user->has_password, 403);

        $this->validate([
            'newPassword' => ['required', 'string', 'max:255', \Illuminate\Validation\Rules\Password::defaults(), 'confirmed'],
        ], ['newPassword.confirmed' => 'Les mots de passe ne correspondent pas.'], ['newPassword' => 'mot de passe']);

        $user->forceFill(['password' => $this->newPassword, 'has_password' => true])->save();
        $this->reset('newPassword', 'newPassword_confirmation');

        $this->dispatch('toast', message: 'Mot de passe enregistré : vous pouvez aussi vous connecter avec lui.', type: 'success');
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

    /* ======================== Notifications ======================== */

    /** Enregistrement automatique à chaque changement de préférence. */
    public function updated(string $name): void
    {
        if (in_array($name, ['notifyMessages', 'notifyFollowed', 'notifyZones'], true) || str_starts_with($name, 'alertCommunes')) {
            $this->savePreferences();
        }
    }

    public function savePreferences(): void
    {
        $data = $this->validate([
            'notifyMessages' => ['boolean'],
            'notifyFollowed' => ['boolean'],
            'notifyZones' => ['boolean'],
            'alertCommunes' => ['array', 'max:15'],
            'alertCommunes.*' => ['string', \Illuminate\Validation\Rule::in(config('immo.communes'))],
        ], [], ['alertCommunes' => 'zones', 'alertCommunes.*' => 'zone']);

        auth()->user()->forceFill(['notification_preferences' => [
            'messages' => $data['notifyMessages'],
            'followed' => $data['notifyFollowed'],
            'zones' => $data['notifyZones'],
            'communes' => array_values(array_unique($data['alertCommunes'])),
        ]])->save();

        $this->dispatch('toast', message: 'Préférences de notification enregistrées.');
    }

    /**
     * Annonceurs suivis : jamais leur nom ni leurs coordonnées, seulement leurs annonces en ligne.
     *
     * @return Collection<int, array{id: int, since: \Illuminate\Support\Carbon, count: int, latest: ?Property}>
     */
    #[Computed]
    public function follows(): Collection
    {
        $follows = \Illuminate\Support\Facades\DB::table('seller_follows')
            ->where('follower_id', auth()->id())
            ->latest()
            ->limit(30)
            ->get(['id', 'seller_id', 'created_at']);

        if ($follows->isEmpty()) {
            return collect();
        }

        $listings = Property::query()->published()
            ->whereIn('user_id', $follows->pluck('seller_id'))
            ->latest('published_at')
            ->get(['id', 'user_id', 'title', 'slug', 'reference', 'type', 'rooms', 'commune', 'price', 'nightly_price', 'lease_duration'])
            ->groupBy('user_id');

        return $follows->map(fn ($follow) => [
            'id' => (int) $follow->id,
            'since' => \Illuminate\Support\Carbon::parse($follow->created_at),
            'count' => $listings->get($follow->seller_id)?->count() ?? 0,
            'latest' => $listings->get($follow->seller_id)?->first(),
        ]);
    }

    /** Ne plus suivre (par l'identifiant du suivi, jamais celui du vendeur). */
    public function unfollow(int $followId): void
    {
        \Illuminate\Support\Facades\DB::table('seller_follows')
            ->where('id', $followId)
            ->where('follower_id', auth()->id())
            ->delete();

        unset($this->follows);
        $this->dispatch('toast', message: 'Vous ne suivez plus cet annonceur.', type: 'info');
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

        // Compte sans mot de passe (créé par code) : confirmation en tapant SUPPRIMER
        $user->has_password
            ? $this->validate(
                ['deletePassword' => ['required', 'string', 'current_password']],
                ['deletePassword.current_password' => 'Mot de passe incorrect.'],
                ['deletePassword' => 'mot de passe'],
            )
            : $this->validate(
                ['deletePassword' => ['required', 'in:SUPPRIMER,supprimer']],
                ['deletePassword.in' => 'Tapez SUPPRIMER pour confirmer.'],
                ['deletePassword' => 'confirmation'],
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
