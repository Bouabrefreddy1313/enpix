<?php

namespace App\Notifications;

use App\Models\Property;
use App\Models\User;

/** Admin : une annonce (nouvelle ou corrigée) attend la validation. */
class PropertySubmitted extends AppNotification
{
    public function __construct(public Property $property, public bool $resubmitted = false)
    {
        $this->afterCommit();
    }

    public function title(User $notifiable): string
    {
        return ($this->resubmitted ? 'Annonce corrigée à valider : ' : 'Nouvelle annonce à valider : ').$this->property->reference;
    }

    public function body(User $notifiable): string
    {
        return '« '.$this->property->title.' » ('.$this->property->commune.') a été soumise par '
            .($this->property->owner?->sellerProfile?->displayName() ?? $this->property->owner?->name ?? 'un vendeur').'.';
    }

    public function url(User $notifiable): string
    {
        return route('admin.moderation.show', $this->property);
    }

    public function icon(): string
    {
        return 'clipboard-document-check';
    }

    public function actionText(): string
    {
        return 'Examiner l\'annonce';
    }
}
