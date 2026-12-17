<?php

namespace App\Notifications;

use App\Models\Property;
use App\Models\User;

/** Admin : un vendeur propose des modifications sur une annonce déjà en ligne. */
class PropertyChangesSubmitted extends AppNotification
{
    public function __construct(public Property $property)
    {
        $this->afterCommit();
    }

    public function title(User $notifiable): string
    {
        return 'Modifications à valider : '.$this->property->reference;
    }

    public function body(User $notifiable): string
    {
        return 'Le vendeur a modifié « '.$this->property->title.' ». La version en ligne reste affichée jusqu\'à votre décision.';
    }

    public function url(User $notifiable): string
    {
        return route('admin.moderation.show', $this->property);
    }

    public function icon(): string
    {
        return 'pencil-square';
    }

    public function actionText(): string
    {
        return 'Comparer les modifications';
    }
}
