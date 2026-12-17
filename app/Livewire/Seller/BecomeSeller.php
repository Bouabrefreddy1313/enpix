<?php

namespace App\Livewire\Seller;

use App\Actions\Auth\RegisterClient;
use App\Enums\SellerType;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * /devenir-vendeur — un client devient vendeur après avoir rempli son profil vendeur.
 * Un seul rôle par compte : il perd l'accès à ses conversations « client » (circuit séparé).
 */
#[Layout('layouts::app-mobile')]
#[Title('Publier un bien')]
class BecomeSeller extends Component
{
    public string $seller_type = 'particulier';

    public string $agency_name = '';

    public string $commune = '';

    public string $whatsapp = '';

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user->isClient(), 403);

        $this->whatsapp = \App\Support\PhoneNumber::national($user->phone);
    }

    public function save(): void
    {
        $user = auth()->user();
        abort_unless($user->isClient(), 403);

        $data = $this->validate(RegisterClient::sellerRules(), [
            'agency_name.required_if' => 'Indiquez le nom de votre agence.',
        ], RegisterClient::attributes());

        RegisterClient::saveSellerProfile($user, $data);
        $user->syncRoles([\Spatie\Permission\Models\Role::findOrCreate(User::ROLE_SELLER, 'web')]);
        RegisterClient::notifyNewSeller($user);

        session()->flash('toast', ['message' => 'Votre espace vendeur est prêt. Publiez votre premier bien !', 'type' => 'success']);

        // Rechargement complet : navigation et menus du vendeur
        $this->redirectRoute('seller.dashboard', navigate: false);
    }

    public function render()
    {
        return view('livewire.seller.become-seller', [
            'sellerTypes' => SellerType::options(),
            'communes' => config('immo.communes'),
        ]);
    }
}
