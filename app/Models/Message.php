<?php

namespace App\Models;

use App\Enums\MessageType;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\File;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Message extends Model implements HasMedia
{
    /** @use HasFactory<\Database\Factories\MessageFactory> */
    use HasFactory, InteractsWithMedia;

    /** @var list<string> */
    protected $fillable = [
        'conversation_id',
        'sender_id',
        'body',
        'type',
        'read_at',
        'is_automatic',
    ];

    protected $attributes = [
        'type' => 'texte',
    ];

    /** Met à jour conversations.updated_at à chaque nouveau message. */
    protected $touches = ['conversation'];

    protected function casts(): array
    {
        return [
            'is_automatic' => 'boolean',
            'type' => MessageType::class,
            'read_at' => 'datetime',
        ];
    }

    /* ---------------------------- Relations ---------------------------- */

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /* ------------------------------ Scopes ----------------------------- */

    #[Scope]
    protected function unread(Builder $query): void
    {
        $query->whereNull('read_at');
    }

    /** Messages non lus que $user doit lire (envoyés par l'autre partie). */
    #[Scope]
    protected function unreadFor(Builder $query, User $user): void
    {
        $query->whereNull('read_at')->where('sender_id', '!=', $user->id);
    }

    /* ------------------------------ Helpers ---------------------------- */

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    public function isFrom(User $user): bool
    {
        return $this->sender_id === $user->id;
    }

    /* ------------------------------ Médias ----------------------------- */

    public function attachment(): ?Media
    {
        return $this->getFirstMedia('attachments');
    }

    /** URL protégée de la pièce jointe (ou de sa miniature). */
    public function attachmentUrl(?string $conversion = null): ?string
    {
        $media = $this->attachment();

        if (! $media) {
            return null;
        }

        $useConversion = $conversion && $media->hasGeneratedConversion($conversion);

        return route('messages.attachment', array_filter(['media' => $media->id, 'conversion' => $useConversion ? $conversion : null]));
    }

    public function registerMediaCollections(): void
    {
        $maxBytes = config('immo.media.attachment_max_kb') * 1024;

        // Disque PRIVÉ : fichiers servis uniquement via MessageAttachmentController (participants)
        $this->addMediaCollection('attachments')
            ->useDisk('local')
            ->singleFile()
            ->acceptsMimeTypes(config('immo.media.attachment_mimes'))
            ->acceptsFile(fn (File $file) => $file->size <= $maxBytes);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // Miniature uniquement pour les images (pas pour les PDF / documents)
        $this->addMediaConversion('thumb')
            ->performOnCollections('attachments')
            ->fit(Fit::Max, 600, 600)
            ->format('webp')
            ->quality(80);
    }
}
