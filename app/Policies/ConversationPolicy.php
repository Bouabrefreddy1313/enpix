<?php

namespace App\Policies;

use App\Enums\PropertyStatus;
use App\Models\Conversation;
use App\Models\Property;
use App\Models\User;

class ConversationPolicy
{
    /** Un client peut écrire à propos d'un bien visible et encore disponible. */
    public function start(User $user, Property $property): bool
    {
        return ! $user->isAdmin()
            && $property->isPubliclyVisible()
            && in_array($property->status, [PropertyStatus::Publie, PropertyStatus::Reserve], true);
    }

    /** Boîte de réception de l'agence. */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Fermer / rouvrir / marquer non lue, notes internes : agence uniquement. */
    public function manage(User $user, Conversation $conversation): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Conversation $conversation): bool
    {
        return $user->isAdmin() || $conversation->belongsToClient($user);
    }

    public function reply(User $user, Conversation $conversation): bool
    {
        return $this->view($user, $conversation) && ($user->isAdmin() || $conversation->isOpen());
    }
}
