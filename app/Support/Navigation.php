<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Onglets de navigation selon le rôle (barre du bas mobile, menu du header desktop).
 *   - invité / client : nav client (Accueil, Rechercher, Favoris, Messages, Profil)
 *   - vendeur         : nav vendeur (Accueil, Mes annonces, « + » Publier, Messages, Profil)
 *   - admin           : nav admin sur le site public (Accueil, Rechercher, Admin, Messages, Profil)
 *
 * Chaque onglet : label, icon, href, match (expression régulière sur le chemin, recalculée en JS),
 * badge (messages non lus), gate (invité → modal de connexion), fab (bouton central surélevé).
 */
final class Navigation
{
    /** @return list<array<string, mixed>> */
    public static function tabs(?User $user, int $unreadMessages = 0): array
    {
        $link = fn (string $name, array $params = [], string $fallback = '#') => Route::has($name) ? route($name, $params) : $fallback;

        return match ($user?->primaryRole()) {
            User::ROLE_SELLER => [
                ['label' => 'Accueil', 'icon' => 'squares-2x2', 'href' => $link('seller.dashboard'), 'match' => '^/vendeur/?$'],
                ['label' => 'Mes annonces', 'icon' => 'home-modern', 'href' => $link('seller.properties.index'), 'match' => '^/vendeur/annonces(?!/creer)'],
                ['label' => 'Publier', 'icon' => 'plus', 'href' => $link('seller.properties.create'), 'match' => '^/vendeur/annonces/creer', 'fab' => true],
                ['label' => 'Messages', 'icon' => 'chat-bubble-left-right', 'href' => $link('conversations.index'), 'match' => '^/messages', 'badge' => $unreadMessages],
                ['label' => 'Profil', 'icon' => 'user', 'href' => $link('profile'), 'match' => '^/profil'],
            ],
            User::ROLE_ADMIN => [
                ['label' => 'Accueil', 'icon' => 'home', 'href' => $link('home', [], url('/')), 'match' => '^/$'],
                ['label' => 'Louer', 'icon' => 'magnifying-glass', 'href' => $link('properties.index'), 'match' => '^/(location|annonce/)'],
                ['label' => 'Admin', 'icon' => 'squares-2x2', 'href' => $link('admin.dashboard'), 'match' => '^/admin/?$'],
                ['label' => 'Messages', 'icon' => 'chat-bubble-left-right', 'href' => $link('admin.conversations.index'), 'match' => '^/admin/messages', 'badge' => $unreadMessages],
                ['label' => 'Profil', 'icon' => 'user', 'href' => $link('profile'), 'match' => '^/profil'],
            ],
            default => [
                ['label' => 'Accueil', 'icon' => 'home', 'href' => $link('home', [], url('/')), 'match' => '^/$'],
                ['label' => 'Louer', 'icon' => 'magnifying-glass', 'href' => $link('properties.index'), 'match' => '^/(location|annonce/)'],
                ['label' => 'Découvrir', 'icon' => 'play-circle', 'href' => $link('discover'), 'match' => '^/decouvrir'],
                ['label' => 'Favoris', 'icon' => 'heart', 'href' => $link('favorites.index'), 'match' => '^/favoris', 'gate' => $user ? null : 'favorites'],
                // gate : pour un invité, ouvre le modal de connexion rapide au lieu de la page
                ['label' => 'Messages', 'icon' => 'chat-bubble-left-right', 'href' => $link('conversations.index'), 'match' => '^/messages', 'badge' => $unreadMessages, 'gate' => $user ? null : 'messages'],
                [
                    'label' => $user ? 'Profil' : 'Connexion',
                    'icon' => 'user',
                    'href' => $user ? $link('profile') : $link('login'),
                    'match' => '^/(profil|settings|login|register)',
                ],
            ],
        };
    }
}
