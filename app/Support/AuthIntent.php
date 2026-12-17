<?php

namespace App\Support;

use App\Models\Conversation;
use App\Models\Property;
use App\Models\User;
use App\Services\ConversationService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Action demandée par un invité avant la connexion (« Discuter », cœur favori, « Mes messages »),
 * puis exécutée juste après la connexion ou l'inscription.
 *
 *  - Pages /login et /register : ?action=chat&property=12 est mémorisé en session (remember),
 *    puis repris après la connexion (redirectUrl).
 *  - Modal de connexion rapide : le contexte est transmis directement à resolve().
 */
final class AuthIntent
{
    public const SESSION_KEY = 'auth.intent';

    public const ACTIONS = ['chat', 'favorite', 'messages', 'favorites'];

    /** Actions sans bien associé. */
    private const WITHOUT_PROPERTY = ['messages', 'favorites'];

    /**
     * @return array{action: string, property: ?int}|null  contexte valide, ou null
     */
    public static function make(mixed $action, mixed $propertyId = null): ?array
    {
        if (! in_array($action, self::ACTIONS, true)) {
            return null;
        }

        $id = filter_var($propertyId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

        if (! in_array($action, self::WITHOUT_PROPERTY, true) && $id === null) {
            return null;
        }

        return ['action' => $action, 'property' => $id];
    }

    /** Mémorise l'action demandée (paramètres ?action=…&property=… de /login et /register). */
    public static function remember(mixed $action, mixed $propertyId = null): void
    {
        if ($intent = self::make($action, $propertyId)) {
            session()->put(self::SESSION_KEY, $intent);
        }
    }

    /**
     * Exécute l'action en attente pour l'utilisateur qui vient de se connecter.
     *
     * @param  array{action: string, property: ?int}|null  $intent
     * @return array{redirect: ?string, favorited: ?int}
     *                                                    redirect  : page où aller (null = rester sur la page actuelle)
     *                                                    favorited : id du bien ajouté aux favoris
     */
    public static function resolve(User $user, ?array $intent): array
    {
        // Admin → /admin, vendeur → /vendeur (sauf page de leur espace demandée avant la connexion)
        if ($user->isAdmin() || $user->isSeller()) {
            $intended = session()->pull('url.intended');
            $space = url($user->isAdmin() ? '/admin' : '/vendeur');

            return [
                'redirect' => is_string($intended) && str_starts_with($intended, $space) ? $intended : $user->homeUrl(),
                'favorited' => null,
            ];
        }

        $property = $intent && $intent['property']
            ? Property::query()->published()->find($intent['property'])
            : null;

        switch ($intent['action'] ?? null) {
            case 'chat':
                if ($property && Gate::forUser($user)->allows('start', [Conversation::class, $property]) && Route::has('conversations.show')) {
                    session()->forget('url.intended');
                    $conversation = app(ConversationService::class)->open($user, $property);

                    return ['redirect' => route('conversations.show', $conversation), 'favorited' => null];
                }

                return ['redirect' => $property ? route('properties.show', $property) : null, 'favorited' => null];

            case 'favorite':
                if ($property) {
                    $user->favorites()->syncWithoutDetaching([$property->id]);

                    return ['redirect' => null, 'favorited' => $property->id];
                }
                break;

            case 'messages':
                session()->forget('url.intended');

                return ['redirect' => route('conversations.index'), 'favorited' => null];

            case 'favorites':
                session()->forget('url.intended');

                return ['redirect' => route('favorites.index'), 'favorited' => null];
        }

        return ['redirect' => null, 'favorited' => null];
    }

    /**
     * Pages de connexion / inscription : exécute l'action mémorisée, prépare le message de bienvenue
     * et renvoie l'URL de destination (action > page demandée avant la connexion > accueil).
     */
    public static function redirectUrl(User $user, string $welcome): string
    {
        $result = self::resolve($user, session()->pull(self::SESSION_KEY));

        if ($result['favorited']) {
            $welcome .= ' Le bien a été ajouté à vos favoris.';
        }

        session()->flash('toast', ['message' => $welcome, 'type' => 'success']);

        return $result['redirect']
            ?? session()->pull('url.intended', $result['favorited'] ? route('favorites.index') : route('home'));
    }

    /** Prénom pour les messages de bienvenue. */
    public static function firstName(User $user): string
    {
        return \Illuminate\Support\Str::before(trim((string) $user->name), ' ') ?: (string) $user->name;
    }
}
