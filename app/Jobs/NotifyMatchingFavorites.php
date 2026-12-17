<?php

namespace App\Jobs;

use App\Models\Property;
use App\Models\User;
use App\Notifications\MatchingPropertyPublished;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * À la publication d'une annonce : prévient (push) les clients qui ont mis en favori
 * un bien similaire — même commune, même type, même transaction.
 */
class NotifyMatchingFavorites implements ShouldQueue
{
    use Queueable;

    public const MAX_RECIPIENTS = 500;

    public function __construct(public int $propertyId) {}

    public function handle(): void
    {
        $property = Property::query()->find($this->propertyId);

        if (! config('immo.push.notify_favorites') || ! $property?->isPublished()) {
            return;
        }

        $recipients = User::role(User::ROLE_CLIENT)
            ->whereHas('pushSubscriptions')
            ->whereHas('favorites', fn ($q) => $q
                ->whereKeyNot($property->id)
                ->where('commune', $property->commune)
                ->where('type', $property->type)
                ->where('transaction', $property->transaction))
            // Pas deux fois pour la même annonce s'il l'a déjà en favori
            ->whereDoesntHave('favorites', fn ($q) => $q->whereKey($property->id))
            ->limit(self::MAX_RECIPIENTS)
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new MatchingPropertyPublished($property));
        }
    }
}
