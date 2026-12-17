<?php

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Canaux de diffusion (Reverb)
|--------------------------------------------------------------------------
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

/*
 * conversation.{id} — privé ET présence (Echo.private / Echo.join) :
 * le client propriétaire de la conversation OU un admin.
 * Le tableau renvoyé identifie le membre sur le canal de présence ("en train d'écrire…", "dans la discussion").
 */
Broadcast::channel('conversation.{conversation}', function (User $user, Conversation $conversation) {
    // Même règle que ConversationPolicy::view : circuit client ↔ admin OU vendeur ↔ admin, jamais croisé
    if (! $user->can('view', $conversation)) {
        return false;
    }

    return [
        'id' => $user->id,
        'name' => $user->isAdmin() ? config('app.name') : str($user->name)->before(' ')->toString(),
        'role' => $user->primaryRole(),
    ];
});

// Notifications de l'agence : nouveaux messages et nouvelles conversations
Broadcast::channel('admin.inbox', function (User $user) {
    return $user->isAdmin();
});

// Badge "Messages" et notifications du client
Broadcast::channel('user.{id}', function (User $user, int $id) {
    return $user->id === $id;
});
