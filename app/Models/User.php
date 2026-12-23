<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable // implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, HasPushSubscriptions, HasRoles, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_CLIENT = 'client';

    /** Propriétaire ou agence qui dépose des biens (validés par l'admin). */
    public const ROLE_SELLER = 'vendeur';

    /** Un utilisateur n'a qu'un seul rôle. */
    public const ROLES = [self::ROLE_ADMIN, self::ROLE_SELLER, self::ROLE_CLIENT];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    /** Valeurs par défaut (identiques à la base) : un compte classique a un mot de passe. */
    protected $attributes = [
        'has_password' => true,
    ];

    protected $fillable = [
        'name',
        'email',
        'phone',
        'avatar',
        'password',
        'last_seen_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'password' => 'hashed',
            'has_password' => 'boolean',
            'phone_verified_at' => 'datetime',
            'notification_preferences' => 'array',
        ];
    }

    /* ---------------------------- Relations ---------------------------- */

    /** Conversations de cet utilisateur avec l'admin (client : une par bien ; vendeur : support + ses biens). */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /** Messages envoyés par l'utilisateur. */
    public function sentMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    /** Biens mis en favori. */
    public function favorites(): BelongsToMany
    {
        return $this->belongsToMany(Property::class, 'favorites')->withTimestamps();
    }

    /** Note interne de l'agence (admins uniquement — ne jamais exposer au client). */
    public function clientNote(): HasOne
    {
        return $this->hasOne(ClientNote::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(PageVisit::class);
    }

    /** Profil vendeur (type, agence, WhatsApp, vérification) — jamais exposé aux clients. */
    public function sellerProfile(): HasOne
    {
        return $this->hasOne(SellerProfile::class);
    }

    /** Annonceurs (vendeurs) suivis par ce client : alerte à chaque nouvelle annonce. Identité jamais montrée. */
    public function followedSellers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'seller_follows', 'follower_id', 'seller_id')->withTimestamps();
    }

    /** Clients qui suivent ce vendeur (le vendeur n'y a jamais accès). */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'seller_follows', 'seller_id', 'follower_id')->withTimestamps();
    }

    /** Annonces déposées par ce vendeur (ou créées par cet admin). */
    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    /* ------------------------------ Helpers ---------------------------- */

    public function isAdmin(): bool
    {
        return $this->hasRole(self::ROLE_ADMIN);
    }

    public function isSeller(): bool
    {
        return $this->hasRole(self::ROLE_SELLER);
    }

    /** Client = ni admin ni vendeur (les comptes sans rôle sont traités comme des clients). */
    public function isClient(): bool
    {
        return ! $this->isAdmin() && ! $this->isSeller();
    }

    /** Rôle unique de l'utilisateur : admin, vendeur ou client. */
    public function primaryRole(): string
    {
        return match (true) {
            $this->isAdmin() => self::ROLE_ADMIN,
            $this->isSeller() => self::ROLE_SELLER,
            default => self::ROLE_CLIENT,
        };
    }

    /** Vendeur suspendu par l'admin : ses annonces sont masquées et il ne peut plus publier. */
    public function isSuspendedSeller(): bool
    {
        return $this->isSeller() && (bool) $this->sellerProfile?->isSuspended();
    }

    /* ------------------------ Préférences de notification ------------------------ */

    /** Valeurs par défaut : tout est activé, aucune zone choisie. */
    public const NOTIFICATION_DEFAULTS = [
        'messages' => true,   // nouveaux messages (push)
        'followed' => true,   // nouvelle annonce d'un annonceur suivi
        'zones' => true,      // nouvelle annonce dans mes zones / proche de mes favoris
        'communes' => [],     // zones surveillées
    ];

    /** @return array{messages: bool, followed: bool, zones: bool, communes: list<string>} */
    public function notificationPreferences(): array
    {
        return array_merge(self::NOTIFICATION_DEFAULTS, (array) $this->notification_preferences);
    }

    /** L'utilisateur souhaite-t-il ce type de notification ? (messages, followed, zones) */
    public function wantsNotification(string $type): bool
    {
        return (bool) ($this->notificationPreferences()[$type] ?? true);
    }

    /** Page d'accueil après connexion selon le rôle. */
    public function homeUrl(): string
    {
        return match ($this->primaryRole()) {
            self::ROLE_ADMIN => route('admin.dashboard'),
            self::ROLE_SELLER => route('seller.dashboard'),
            default => route('home'),
        };
    }

    public function hasFavorited(Property|int $property): bool
    {
        $id = $property instanceof Property ? $property->id : $property;

        return $this->relationLoaded('favorites')
            ? $this->favorites->contains('id', $id)
            : $this->favorites()->whereKey($id)->exists();
    }

    /** Considéré "en ligne" s'il a été actif dans les 5 dernières minutes. */
    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes(5));
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn (string $name) => Str::of($name)->substr(0, 1))
            ->implode('');
    }

    /** URL publique de l'avatar (chemin stocké sur le disque "public"), ou null. */
    protected function avatarUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (blank($this->avatar)) {
                return null;
            }

            return Str::startsWith($this->avatar, ['http://', 'https://'])
                ? $this->avatar
                : Storage::disk('public')->url($this->avatar);
        });
    }
}
