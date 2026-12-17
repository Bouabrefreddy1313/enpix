<?php

namespace App\Notifications;

use App\Models\Property;
use App\Models\User;

/** Vendeur : annonce refusée (ou modifications refusées), avec le motif. */
class PropertyRejected extends AppNotification
{
    public function __construct(public Property $property, public string $reason, public bool $changesOnly = false)
    {
        $this->afterCommit();
    }

    public function title(User $notifiable): string
    {
        return $this->changesOnly ? 'Modifications non validées' : 'Annonce refusée : '.$this->property->reference;
    }

    public function body(User $notifiable): string
    {
        return ($this->changesOnly
            ? 'Les modifications de « '.$this->property->title.' » n\'ont pas été validées (la version en ligne reste inchangée). Motif : '
            : '« '.$this->property->title.' » n\'a pas été validée. Motif : ').$this->reason;
    }

    public function url(User $notifiable): string
    {
        return route('seller.properties.index', ['onglet' => $this->changesOnly ? 'en-ligne' : 'refusees']);
    }

    public function icon(): string
    {
        return 'x-circle';
    }

    public function tone(): string
    {
        return 'danger';
    }

    public function actionText(): string
    {
        return 'Voir mes annonces';
    }
}
