<?php

namespace App\Services;

use App\Enums\MessageType;
use App\Events\MessageSent;
use App\Events\MessageRead;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Property;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use App\Models\User;
use App\Notifications\NewMessageReceived;
use App\Support\UnreadMessages;
use Illuminate\Support\Facades\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MessageService
{
    public const MAX_LENGTH = 2000;

    /**
     * Enregistre un message (texte et/ou pièce jointe), met à jour la conversation
     * et le compteur de non-lus du destinataire, puis le diffuse en temps réel.
     */
    public function send(Conversation $conversation, User $sender, ?string $body, ?UploadedFile $attachment = null): Message
    {
        $body = filled($body) ? Str::limit(trim($body), self::MAX_LENGTH, '') : null;

        $type = match (true) {
            $attachment === null => MessageType::Texte,
            str_starts_with((string) $attachment->getMimeType(), 'image/') => MessageType::Image,
            default => MessageType::Fichier,
        };

        $message = DB::transaction(function () use ($conversation, $sender, $body, $type) {
            $message = $conversation->messages()->create([
                'sender_id' => $sender->id,
                'body' => $body,
                'type' => $type,
            ]);

            // Compteur du destinataire : l'agence si le client écrit, le client sinon
            $counter = $conversation->belongsToClient($sender) ? 'admin_unread_count' : 'client_unread_count';

            Conversation::query()->whereKey($conversation->id)->update([
                'last_message_at' => $message->created_at,
                $counter => DB::raw($counter.' + 1'),
            ]);

            return $message;
        });

        if ($attachment) {
            $message->addMedia($attachment)
                ->usingFileName(Str::uuid().'.'.Str::lower($attachment->getClientOriginalExtension() ?: $attachment->guessExtension() ?: 'bin'))
                ->usingName(Str::limit(pathinfo($attachment->getClientOriginalName(), PATHINFO_FILENAME), 120, ''))
                ->toMediaCollection('attachments');
        }

        $conversation->refresh()->loadMissing('property');
        $message->setRelation('conversation', $conversation)->setRelation('sender', $sender);
        UnreadMessages::forget($conversation);

        // Diffusion temps réel : une panne de Reverb ne doit jamais empêcher l'enregistrement du message
        rescue(fn () => MessageSent::dispatch($message), report: true);
        $this->pushToRecipients($message);

        $this->autoReplyWhenClosed($conversation, $sender);

        return $message;
    }

    /**
     * Client qui écrit en dehors des horaires de l'agence : réponse automatique (une fois par 12 h et par
     * discussion) « Nous sommes fermés, nous vous répondrons demain dès 8 h. »
     */
    private function autoReplyWhenClosed(Conversation $conversation, User $sender): void
    {
        if (! $conversation->belongsToClient($sender) || \App\Support\OpeningHours::isOpen()) {
            return;
        }

        $recent = $conversation->messages()->where('is_automatic', true)->where('created_at', '>=', now()->subHours(12))->exists();
        $agent = User::role(User::ROLE_ADMIN)->orderBy('id')->first();

        if ($recent || ! $agent) {
            return;
        }

        $reply = $conversation->messages()->create([
            'sender_id' => $agent->id,
            'body' => \App\Support\OpeningHours::closedMessage(),
            'type' => MessageType::Texte,
            'is_automatic' => true,
        ]);

        Conversation::query()->whereKey($conversation->id)->update(['last_message_at' => $reply->created_at]);
        $reply->setRelation('conversation', $conversation)->setRelation('sender', $agent);
        rescue(fn () => MessageSent::dispatch($reply), report: false);
    }

    public const MAX_PROPERTY_PHOTOS = 10;

    /**
     * Envoie des photos du bien (déjà en ligne) dans la conversation : une bulle par photo.
     * Les fichiers sont COPIÉS en pièces jointes privées (la suppression d'une photo de l'annonce
     * n'efface pas l'historique de la discussion).
     *
     * @param  list<int>  $mediaIds
     * @return int nombre de photos envoyées
     */
    public function sendPropertyPhotos(Conversation $conversation, User $sender, array $mediaIds): int
    {
        $property = $conversation->property;

        if (! $property) {
            return 0;
        }

        $photos = Media::query()
            ->where('model_type', $property->getMorphClass())
            ->where('model_id', $property->id)
            ->whereIn('collection_name', ['cover', 'images'])
            ->whereIn('id', array_slice(array_map('intval', $mediaIds), 0, self::MAX_PROPERTY_PHOTOS))
            ->orderBy('order_column')
            ->get();

        foreach ($photos as $photo) {
            $message = DB::transaction(function () use ($conversation, $sender) {
                $message = $conversation->messages()->create([
                    'sender_id' => $sender->id,
                    'body' => null,
                    'type' => MessageType::Image,
                ]);

                $counter = $conversation->belongsToClient($sender) ? 'admin_unread_count' : 'client_unread_count';
                Conversation::query()->whereKey($conversation->id)->update([
                    'last_message_at' => $message->created_at,
                    $counter => DB::raw($counter.' + 1'),
                ]);

                return $message;
            });

            $photo->copy($message, 'attachments', 'local');

            $message->setRelation('conversation', $conversation->refresh()->loadMissing('property'))->setRelation('sender', $sender);
            rescue(fn () => MessageSent::dispatch($message), report: true);
        }

        UnreadMessages::forget($conversation);

        if (isset($message)) {
            $this->pushToRecipients($message); // une seule notification pour le lot de photos
        }

        return $photos->count();
    }

    /**
     * Notification "nouveau message" (cloche, push si abonné, e-mail si hors ligne) :
     * à l'agence si le client / vendeur écrit, au participant sinon. Envoyée en file d'attente.
     */
    private function pushToRecipients(Message $message): void
    {
        $conversation = $message->conversation;

        $recipients = $message->sender_id === $conversation->user_id
            ? User::role(User::ROLE_ADMIN)->get()
            : User::query()->whereKey($conversation->user_id)->get();

        if ($recipients->isNotEmpty()) {
            rescue(fn () => Notification::send($recipients, new NewMessageReceived($message)), report: true);
        }
    }

    /**
     * Marque comme lus les messages reçus par $reader et remet son compteur à zéro.
     */
    public function markAsRead(Conversation $conversation, User $reader): int
    {
        $counter = $conversation->belongsToClient($reader) ? 'client_unread_count' : 'admin_unread_count';

        $updated = DB::transaction(function () use ($conversation, $reader, $counter) {
            $updated = $conversation->messages()
                ->whereNull('read_at')
                ->where('sender_id', '!=', $reader->id)
                ->update(['read_at' => now()]);

            if ($conversation->{$counter} !== 0) {
                Conversation::query()->whereKey($conversation->id)->update([$counter => 0]);
                $conversation->{$counter} = 0;
                $conversation->syncOriginalAttribute($counter);
            }

            return $updated;
        });

        UnreadMessages::forget($conversation);

        if ($updated > 0) {
            rescue(fn () => MessageRead::dispatch($conversation->id, $reader->id), report: true);
        }

        return $updated;
    }
}
