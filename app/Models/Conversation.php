<?php

namespace App\Models;

use App\Enums\ConversationStatus;
use App\Enums\ConversationType;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Une conversation = un participant (client OU vendeur) + l'admin, éventuellement à propos d'un bien.
 *
 *  - client_admin  : client ↔ admin à propos d'un bien (index unique property_id + user_id) ;
 *  - vendeur_admin : vendeur ↔ admin, support général (property_id nul) ou à propos d'une de ses annonces.
 * Un client et un vendeur ne sont JAMAIS dans la même conversation : l'admin sert d'intermédiaire.
 * "user_id" / client() désigne le participant non-admin.
 */
class Conversation extends Model
{
    /** @use HasFactory<\Database\Factories\ConversationFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'type',
        'property_id',
        'user_id',
        'last_message_at',
        'admin_unread_count',
        'client_unread_count',
        'status',
    ];

    protected $attributes = [
        'type' => 'client_admin',
        'status' => 'ouverte',
        'admin_unread_count' => 0,
        'client_unread_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => ConversationType::class,
            'status' => ConversationStatus::class,
            'last_message_at' => 'datetime',
            'visit_requested_at' => 'datetime',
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

    /** Conversations visibles par cet utilisateur : les siennes, du circuit qui correspond à son rôle. */
    #[Scope]
    protected function forClient(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id)->where('type', self::typeFor($user));
    }

    #[Scope]
    protected function ofType(Builder $query, ConversationType $type): void
    {
        $query->where('type', $type);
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

    /** L'utilisateur est-il le participant (non-admin) de cette conversation ? */
    public function belongsToClient(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    public function isWithSeller(): bool
    {
        return $this->type === ConversationType::VendeurAdmin;
    }

    /** Circuit de messagerie d'un utilisateur selon son rôle (vendeur → vendeur_admin, sinon client_admin). */
    public static function typeFor(User $user): ConversationType
    {
        return $user->isSeller() ? ConversationType::VendeurAdmin : ConversationType::ClientAdmin;
    }

    /** Nombre de messages non lus pour l'utilisateur donné (admin ou client). */
    public function unreadCountFor(User $user): int
    {
        return $this->belongsToClient($user) ? $this->client_unread_count : $this->admin_unread_count;
    }
}
