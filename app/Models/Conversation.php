<?php

namespace App\Models;

use App\Enums\ConversationStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Une conversation = un client + un bien (index unique property_id + user_id).
 */
class Conversation extends Model
{
    /** @use HasFactory<\Database\Factories\ConversationFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'property_id',
        'user_id',
        'last_message_at',
        'admin_unread_count',
        'client_unread_count',
        'status',
    ];

    protected $attributes = [
        'status' => 'ouverte',
        'admin_unread_count' => 0,
        'client_unread_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => ConversationStatus::class,
            'last_message_at' => 'datetime',
            'admin_unread_count' => 'integer',
            'client_unread_count' => 'integer',
        ];
    }

    /* ---------------------------- Relations ---------------------------- */

    public function property(): BelongsTo
    {
        // withTrashed : la conversation reste lisible si l'annonce est archivée
        return $this->belongsTo(Property::class)->withTrashed();
    }

    /** Le client à l'origine de la conversation. */
    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /* ------------------------------ Scopes ----------------------------- */

    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('status', ConversationStatus::Ouverte);
    }

    #[Scope]
    protected function forClient(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id);
    }

    #[Scope]
    protected function unreadByAdmin(Builder $query): void
    {
        $query->where('admin_unread_count', '>', 0);
    }

    /** Tri "boîte de réception" : conversations les plus récemment actives en premier. */
    #[Scope]
    protected function inboxOrder(Builder $query): void
    {
        $query->orderByDesc('last_message_at')->orderByDesc('id');
    }

    /* ------------------------------ Helpers ---------------------------- */

    public function isOpen(): bool
    {
        return $this->status === ConversationStatus::Ouverte;
    }

    public function belongsToClient(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    /** Nombre de messages non lus pour l'utilisateur donné (admin ou client). */
    public function unreadCountFor(User $user): int
    {
        return $this->belongsToClient($user) ? $this->client_unread_count : $this->admin_unread_count;
    }
}
