<?php

namespace App\Policies;

use App\Models\ClientNote;
use App\Models\User;

/** Notes internes sur les clients : visibles et modifiables par l'agence uniquement. */
class ClientNotePolicy
{
    public function view(User $user, ClientNote $note): bool
    {
        return $user->isAdmin();
    }

    public function upsert(User $user): bool
    {
        return $user->isAdmin();
    }
}
