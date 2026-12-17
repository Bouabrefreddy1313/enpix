<?php

namespace App\Policies;

use App\Models\User;

/**
 * Espace client : chacun ne modifie / supprime que son propre compte.
 * Un compte admin ne peut pas être supprimé depuis l'espace client (évite de verrouiller l'agence).
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, User $model): bool
    {
        return $user->is($model);
    }

    public function delete(User $user, User $model): bool
    {
        return $user->is($model) && ! $model->isAdmin();
    }
}
