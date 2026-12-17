<?php

namespace App\Policies;

use App\Enums\ConversationType;
use App\Models\Conversation;
use App\Models\Property;
use App\Models\User;

/**
 * Deux circuits étanches, l'admin étant toujours l'intermédiaire :
 *  - client_admin  : seul le client concerné et l'admin y ont accès ;
 *  - vendeur_admin : seul le vendeur concerné et l'admin y ont accès.
 * Un vendeur ne lit JAMAIS une conversation client (et inversement), même sur son propre bien.
 */
class ConversationPolicy
{
    /** Un client peut écrire à l'agence à propos d'un bien visible. */
    public function start(User $user, Property $property): bool
    {
        return $user->isClient() && $property->isPubliclyVisible();
    }

    /** Un vendeur non suspendu peut écrire à l'admin (support, ou à propos d'une de SES annonces). */
    public function startSellerThread(User $user, ?Property $property = null): bool
    {
        return $user->isSeller()
            && ! $user->isSuspendedSeller()
            && ($property === null || $property->isOwnedBy($user));
    }

    /** Boîte de réception de l'agence. */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Fermer / rouvrir / marquer non lue, notes internes, contacter le vendeur : agence uniquement. */
    public function manage(User $user, Conversation $conversation): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Conversation $conversation): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $expected = $user->isSeller() ? ConversationType::VendeurAdmin : ConversationType::ClientAdmin;

        return $conversation->type === $expected && $conversation->belongsToClient($user);
    }

    public function reply(User $user, Conversation $conversation): bool
    {
        return $this->view($user, $conversation)
            && ($user->isAdmin() || ($conversation->isOpen() && ! $user->isSuspendedSeller()));
    }
}
