<?php

namespace App\Notifications;

use App\Models\User;

/** Admin : un nouveau vendeur s'est inscrit (ou un client est devenu vendeur). */
class SellerRegistered extends AppNotification
{
    public function __construct(public User $seller)
    {
        $this->afterCommit();
    }

    public function title(User $notifiable): string
    {
        return 'Nouveau vendeur : '.($this->seller->sellerProfile?->displayName() ?? $this->seller->name);
    }

    public function body(User $notifiable): string
    {
        $profile = $this->seller->sellerProfile;

        return ($profile?->type?->label() ?? 'Vendeur').($profile?->commune ? ' à '.$profile->commune : '')
            .' — pensez à vérifier ce vendeur avant de valider ses annonces.';
    }

    public function url(User $notifiable): string
    {
        return route('admin.sellers.index', ['q' => $this->seller->email]);
    }

    public function icon(): string
    {
        return 'user-plus';
    }

    public function actionText(): string
    {
        return 'Voir le vendeur';
    }
}
