<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Base des notifications EnPix : enregistrées en base (cloche du header) et envoyées par e-mail,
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
        return ['database', 'mail'];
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
