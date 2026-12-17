<?php

namespace App\Policies;

use App\Models\QuickReply;
use App\Models\User;

/** Réponses rapides : réservées à l'agence. */
class QuickReplyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, QuickReply $reply): bool
    {
        return $user->isAdmin();
    }
}
