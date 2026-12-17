<?php

namespace App\Notifications;

use App\Models\Message;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Notification push "nouveau message" — envoyée au client (réponse de l'agence)
 * ou aux admins (message d'un client), même application fermée.
 */
class NewMessageReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Message $message)
    {
        $this->afterCommit();
    }

    public function via(User $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(User $notifiable, Notification $notification): WebPushMessage
    {
        $conversation = $this->message->conversation;
        $property = $conversation->property;
        $fromClient = $this->message->sender_id === $conversation->user_id;

        $title = $fromClient
            ? Str::before((string) $this->message->sender?->name, ' ').' · '.($property?->reference ?? 'Message')
            : config('app.name').' vous a répondu';

        $body = filled($this->message->body)
            ? Str::limit($this->message->body, 120)
            : ($this->message->type->value === 'image' ? '📷 Photo' : '📎 Fichier');

        $url = $notifiable->isAdmin()
            ? route('admin.conversations.index', ['c' => $conversation->id])
            : route('conversations.show', $conversation);

        return (new WebPushMessage)
            ->title($title)
            ->body($fromClient ? $body : ($property ? Str::limit($property->title, 40).' — ' : '').$body)
            ->icon('/icons/icon-192.png')
            ->badge('/icons/badge-96.png')
            ->tag('conversation-'.$conversation->id)
            ->renotify()
            ->lang('fr')
            ->data(['url' => $url])
            ->options(['TTL' => 86400, 'urgency' => 'high', 'topic' => 'conversation-'.$conversation->id]);
    }
}
