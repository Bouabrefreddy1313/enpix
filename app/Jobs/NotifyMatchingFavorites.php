<?php

namespace App\Jobs;

use App\Models\Property;
use App\Models\User;
use App\Notifications\MatchingPropertyPublished;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * À la (première) publication d'une annonce, prévient les clients intéressés — cloche + push :
 *   1. ceux qui SUIVENT l'annonceur (préférence « followed ») ;
 *   2. ceux qui surveillent la commune (préférence « zones », communes choisies, location / vente) ;
 *   3. ceux qui ont en favori un bien semblable : même commune, type et transaction (préférence « zones »).
 * Un client ne reçoit qu'UNE notification par annonce (motif le plus précis). Jamais le propriétaire,
 * ni les admins ni les vendeurs.
 */
class NotifyMatchingFavorites implements ShouldQueue
{
    use Queueable;

    public const MAX_RECIPIENTS = 2000;

    public function __construct(public int $propertyId) {}

    public function handle(): void
    {
        $property = Property::query()->find($this->propertyId);

        if (! config('immo.push.new_listing_alerts') || ! $property?->isPubliclyVisible()) {
            return;
        }

        /** @var Collection<int, array{user: User, reason: string}> $recipients user_id => destinataire */
        $recipients = collect();

        $add = function (Collection $users, string $reason) use ($recipients) {
            foreach ($users as $user) {
                if (! $recipients->has($user->id) && $recipients->count() < self::MAX_RECIPIENTS) {
                    $recipients->put($user->id, ['user' => $user, 'reason' => $reason]);
                }
            }
        };

        // 1. Abonnés de l'annonceur
        if ($property->user_id) {
            $add($this->clients($property)
                ->whereHas('followedSellers', fn ($q) => $q->whereKey($property->user_id))
                ->get()
                ->filter(fn (User $u) => $u->wantsNotification('followed')), 'followed');
        }

        // 2. Zones surveillées (commune + éventuellement location / vente)
        $add($this->clients($property)
            ->whereJsonContains('notification_preferences->communes', $property->commune)
            ->get()
            ->filter(function (User $u) use ($property) {
                $prefs = $u->notificationPreferences();

                return $prefs['zones'] && (! $prefs['transaction'] || $prefs['transaction'] === $property->transaction->value);
            }), 'zone');

        // 3. Biens semblables aux favoris
        $add($this->clients($property)
            ->whereHas('favorites', fn ($q) => $q
                ->whereKeyNot($property->id)
                ->where('commune', $property->commune)
                ->where('type', $property->type)
                ->where('transaction', $property->transaction))
            ->whereDoesntHave('favorites', fn ($q) => $q->whereKey($property->id))
            ->get()
            ->filter(fn (User $u) => $u->wantsNotification('zones')), 'favorites');

        foreach ($recipients->groupBy('reason') as $reason => $group) {
            Notification::send($group->pluck('user'), new MatchingPropertyPublished($property, $reason));
        }
    }

    /** Clients uniquement (ni admin, ni vendeur), jamais le propriétaire de l'annonce. */
    private function clients(Property $property): Builder
    {
        return User::query()
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', [User::ROLE_ADMIN, User::ROLE_SELLER]))
            ->when($property->user_id, fn ($q) => $q->whereKeyNot($property->user_id))
            ->limit(self::MAX_RECIPIENTS);
    }
}
