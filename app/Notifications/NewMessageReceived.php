<?php

namespace App\Notifications;

use App\Models\Message;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * "Nouveau message" — aux admins (message d'un client ou d'un vendeur) ou au participant (réponse de l'agence).
 *  - cloche (base de données) : toujours ;
 *  - push : si l'appareil est abonné ;
 *  - e-mail : seulement si le destinataire n'est pas en ligne (évite un e-mail par message pendant une discussion).
 * Côté client et vendeur, l'interlocuteur est toujours « EnPix », jamais l'autre partie.
 */
class NewMessageReceived extends AppNotification
{
    public function __construct(public Message $message)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        $channels = ['database'];

        // Push : si l'appareil est abonné et que l'utilisateur n'a pas coupé les notifications de messages
        if ($notifiable->wantsNotification('messages') && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        if (! $notifiable->isOnline()) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    private function fromParticipant(): bool
    {
        return $this->message->sender_id === $this->message->conversation->user_id;
    }

    public function title(User $notifiable): string
    {
        $conversation = $this->message->conversation;

        if (! $this->fromParticipant()) {
            return config('app.name').' vous a répondu';
        }

        $who = $conversation->isWithSeller() ? 'Vendeur' : 'Client';

        return $who.' · '.Str::before((string) $this->message->sender?->name, ' ')
            .($conversation->property ? ' · '.$conversation->property->reference : '');
    }

    public function body(User $notifiable): string
    {
        $text = filled($this->message->body)
            ? Str::limit($this->message->body, 120)
            : ($this->message->type->value === 'image' ? '📷 Photo' : '📎 Fichier');

        $property = $this->message->conversation->property;

        return ! $this->fromParticipant() && $property ? Str::limit($property->title, 40).' — '.$text : $text;
    }

    public function url(User $notifiable): string
    {
        $conversation = $this->message->conversation;

        return $notifiable->isAdmin()
            ? route('admin.conversations.index', ['c' => $conversation->id, 'type' => $conversation->type->value])
            : route('conversations.show', $conversation);
    }

    public function icon(): string
    {
        return 'chat-bubble-left-right';
    }

    public function actionText(): string
    {
        return 'Lire le message';
    }

    public function toWebPush(User $notifiable, Notification $notification): WebPushMessage
    {
        $conversation = $this->message->conversation;

        return (new WebPushMessage)
            ->title($this->title($notifiable))
            ->body($this->body($notifiable))
            ->icon('/icons/icon-192.png')
            ->badge('/icons/badge-96.png')
            ->tag('conversation-'.$conversation->id)
            ->renotify()
            ->lang('fr')
            ->data(['url' => $this->url($notifiable)])
            ->options(['TTL' => 86400, 'urgency' => 'high', 'topic' => 'conversation-'.$conversation->id]);
    }
}
