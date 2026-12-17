<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Base des notifications EnPix : enregistrées en base (cloche du header), envoyées par e-mail
 * et en notification push (même application fermée) si l'appareil est abonné,
 * en français, via la file d'attente (cron queue:work sur Hostinger).
 *
 * Chaque notification définit : titre, texte, lien, icône (Heroicons) et éventuellement le bouton de l'e-mail.
 */
abstract class AppNotification extends Notification implements ShouldQueue
{
    use Queueable;

    abstract public function title(User $notifiable): string;

    abstract public function body(User $notifiable): string;

    abstract public function url(User $notifiable): string;

    /** Icône Heroicons affichée dans la cloche. */
    public function icon(): string
    {
        return 'bell';
    }

    /** Couleur de l'icône : primary | success | warning | danger. */
    public function tone(): string
    {
        return 'primary';
    }

    public function actionText(): string
    {
        return 'Voir';
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return array_merge(['database', 'mail'], $this->pushChannels($notifiable));
    }

    /** Canal push si l'utilisateur a activé les notifications sur au moins un appareil. */
    protected function pushChannels(User $notifiable): array
    {
        return $notifiable->pushSubscriptions()->exists() ? [WebPushChannel::class] : [];
    }

    /** Regroupement des notifications push (une seule notification visible par sujet). */
    public function pushTag(): string
    {
        return Str::kebab(class_basename($this));
    }

    public function toWebPush(User $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->title($notifiable))
            ->body(Str::limit($this->body($notifiable), 160))
            ->icon('/icons/icon-192.png')
            ->badge('/icons/badge-96.png')
            ->tag($this->pushTag())
            ->lang('fr')
            ->data(['url' => $this->url($notifiable)])
            ->options(['TTL' => 3 * 86400, 'urgency' => 'normal']);
    }

    /** @return array<string, mixed> */
    public function toArray(User $notifiable): array
    {
        return [
            'title' => $this->title($notifiable),
            'body' => Str::limit($this->body($notifiable), 200),
            'url' => $this->url($notifiable),
            'icon' => $this->icon(),
            'tone' => $this->tone(),
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title($notifiable))
            ->greeting('Bonjour '.Str::before(trim((string) $notifiable->name), ' ').',')
            ->line($this->body($notifiable))
            ->action($this->actionText(), $this->url($notifiable))
            ->salutation('L\'équipe '.config('app.name'));
    }

    /** Nom de la notification en base (court, lisible). */
    public function databaseType(object $notifiable): string
    {
        return Str::kebab(class_basename($this));
    }
}
