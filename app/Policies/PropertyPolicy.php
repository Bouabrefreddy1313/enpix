<?php

namespace App\Policies;

use App\Enums\PropertyStatus;
use App\Models\Property;
use App\Models\User;

/**
 * Annonces : l'admin gère tout ; le vendeur gère SES annonces dans les limites du cycle de validation.
 * La consultation publique d'une annonce publiée ne passe pas par cette policy (scope Property::published()).
 *
 * Le vendeur ne change JAMAIS lui-même le statut (sauf loué / vendu), ni le propriétaire, ni la mise en avant.
 */
class PropertyPolicy
{
    /** Liste "Mes annonces" (vendeur) ou back-office (admin). */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isSeller();
    }

    /** Détail privé (aperçu, statistiques, journal) : admin ou propriétaire. */
    public function view(User $user, Property $property): bool
    {
        return $user->isAdmin() || ($user->isSeller() && $property->isOwnedBy($user));
    }

    /** Déposer une annonce : admin, ou vendeur non suspendu. */
    public function create(User $user): bool
    {
        return $user->isAdmin() || ($user->isSeller() && ! $user->isSuspendedSeller());
    }

    /**
     * Modifier : admin, ou vendeur propriétaire non suspendu, hors examen en cours.
     * Une annonce publiée reste modifiable : les changements passent alors en validation (pending_changes).
     */
    public function update(User $user, Property $property): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isSeller()
            && $property->isOwnedBy($user)
            && ! $user->isSuspendedSeller()
            && $property->status->isEditableBySeller();
    }

    /** Soumettre à la validation (brouillon, à corriger, refusée). */
    public function submit(User $user, Property $property): bool
    {
        return $user->isSeller()
            && $property->isOwnedBy($user)
            && ! $user->isSuspendedSeller()
            && $property->status->isSubmittable();
    }

    /** Approuver / refuser / demander des corrections : admin uniquement. */
    public function approve(User $user, Property $property): bool
    {
        return $user->isAdmin();
    }

    /** Le vendeur peut indiquer lui-même que son bien est loué ou vendu (sans validation). */
    public function close(User $user, Property $property): bool
    {
        return $user->isAdmin()
            || ($user->isSeller() && $property->isOwnedBy($user) && in_array($property->status, [PropertyStatus::Publie, PropertyStatus::Reserve], true));
    }

    /** Mettre en avant, changer le propriétaire ou le statut librement : admin uniquement. */
    public function manage(User $user, Property $property): bool
    {
        return $user->isAdmin();
    }

    public function duplicate(User $user, Property $property): bool
    {
        return $user->isAdmin();
    }

    /**
     * Avantages EnPix (frais d'agence réduits, visite à prix réduit) : réservés à l'ADMIN.
     * Un vendeur ne peut jamais les activer, ni sur sa propre annonce.
     */
    public function manageOffers(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Supprimer : admin ; le vendeur seulement ses brouillons. */
    public function delete(User $user, Property $property): bool
    {
        return $user->isAdmin()
            || ($user->isSeller() && $property->isOwnedBy($user) && $property->status === PropertyStatus::Brouillon);
    }

    public function restore(User $user, Property $property): bool
    {
        return $user->isAdmin();
    }

    /** Suppression définitive : désactivée (soft delete uniquement). */
    public function forceDelete(User $user, Property $property): bool
    {
        return false;
    }
}
