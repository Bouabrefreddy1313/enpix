<?php

namespace App\Notifications;

use App\Models\Property;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Nouvelle annonce publiée qui intéresse un client (voir App\Jobs\NotifyMatchingFavorites) :
 *  - followed  : un annonceur qu'il suit a publié (son identité n'est JAMAIS révélée) ;
 *  - zone      : dans une commune qu'il surveille ;
 *  - favorites : semblable à ses favoris (même commune et même type).
 * Cloche + push (même application fermée) ; pas d'e-mail.
 */
class MatchingPropertyPublished extends AppNotification
{
    public const REASONS = ['followed', 'zone', 'favorites'];

    public function __construct(public Property $property, public string $reason = 'favorites') {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return array_merge(['database'], $this->pushChannels($notifiable));
    }

    public function title(User $notifiable): string
    {
        return match ($this->reason) {
            'followed' => 'Nouvelle annonce d\'un annonceur que vous suivez',
            'zone' => 'Nouveau logement à louer à '.$this->property->commune,
            default => 'Nouveau logement pour vous à '.$this->property->commune,
        };
    }

    public function body(User $notifiable): string
    {
        return Str::limit($this->property->title, 70).' — '.$this->property->formatted_price;
    }

    public function url(User $notifiable): string
    {
        return route('properties.show', $this->property).'?utm_source=push';
    }

    public function icon(): string
    {
        return $this->reason === 'followed' ? 'user-plus' : 'map-pin';
    }

    public function pushTag(): string
    {
        return 'property-'.$this->property->id;
    }

    public function toWebPush(User $notifiable, Notification $notification): WebPushMessage
    {
        $message = parent::toWebPush($notifiable, $notification);

        if ($image = $this->property->coverUrl('og') ?? $this->property->coverUrl('card')) {
            $message->image($image);
        }

        return $message;
    }
}
