<?php

namespace App\Notifications;

use App\Models\Property;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Notification push (optionnelle) : nouvelle annonce semblable aux favoris du client
 * (même commune, même type, même transaction). Voir App\Jobs\NotifyMatchingFavorites.
 */
class MatchingPropertyPublished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Property $property) {}

    public function via(User $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(User $notifiable, Notification $notification): WebPushMessage
    {
        $p = $this->property;

        $message = (new WebPushMessage)
            ->title('Nouveau bien pour vous à '.$p->commune)
            ->body(Str::limit($p->title, 70).' — '.$p->formatted_price)
            ->icon('/icons/icon-192.png')
            ->badge('/icons/badge-96.png')
            ->tag('property-'.$p->id)
            ->lang('fr')
            ->data(['url' => route('properties.show', $p).'?utm_source=push'])
            ->options(['TTL' => 3 * 86400, 'urgency' => 'normal']);

        if ($image = $p->coverUrl('og') ?? $p->coverUrl('card')) {
            $message->image($image);
        }

        return $message;
    }
}
