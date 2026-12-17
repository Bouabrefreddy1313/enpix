<?php

namespace App\Notifications;

use App\Models\Property;
use App\Models\User;

/** Vendeur : l'admin demande des corrections avant de publier. */
class PropertyChangesRequested extends AppNotification
{
    public function __construct(public Property $property, public string $comment)
    {
        $this->afterCommit();
    }

    public function title(User $notifiable): string
    {
        return 'Corrections demandées : '.$this->property->reference;
    }

    public function body(User $notifiable): string
    {
        return '« '.$this->property->title.' » : '.$this->comment;
    }

    public function url(User $notifiable): string
    {
        return route('seller.properties.edit', $this->property);
    }

    public function icon(): string
    {
        return 'exclamation-triangle';
    }

    public function tone(): string
    {
        return 'warning';
    }

    public function actionText(): string
    {
        return 'Corriger mon annonce';
    }
}
