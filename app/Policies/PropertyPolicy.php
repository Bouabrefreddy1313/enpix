<?php

namespace App\Policies;

use App\Models\Property;
use App\Models\User;

/**
 * Seul l'admin gère les annonces. La consultation publique d'une annonce publiée
 * ne passe pas par cette policy (voir le scope Property::published()).
 */
class PropertyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Property $property): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Property $property): bool
    {
        return $user->isAdmin();
    }

    public function duplicate(User $user, Property $property): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Property $property): bool
    {
        return $user->isAdmin();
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
