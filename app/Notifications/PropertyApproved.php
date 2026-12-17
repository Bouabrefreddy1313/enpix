<?php

namespace App\Notifications;

use App\Models\Property;
use App\Models\User;

/** Vendeur : annonce approuvée (ou modifications approuvées) — avec le lien public. */
class PropertyApproved extends AppNotification
{
    public function __construct(public Property $property, public bool $changesOnly = false)
    {
        $this->afterCommit();
    }

    public function title(User $notifiable): string
    {
        return $this->changesOnly
            ? 'Vos modifications sont en ligne'
            : 'Votre annonce est en ligne 🎉';
    }

    public function body(User $notifiable): string
    {
        return $this->changesOnly
            ? 'Les modifications de « '.$this->property->title.' » ('.$this->property->reference.') ont été validées.'
            : '« '.$this->property->title.' » ('.$this->property->reference.') a été validée et est maintenant visible sur '.config('app.name').'.';
    }

    public function url(User $notifiable): string
    {
        return route('properties.show', $this->property);
    }

    public function icon(): string
    {
        return 'check-badge';
    }

    public function tone(): string
    {
        return 'success';
    }

    public function actionText(): string
    {
        return 'Voir mon annonce';
    }
}
