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

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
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
        ];
    }

    /* ---------------------------- Relations ---------------------------- */

    /** Conversations ouvertes par ce client (une par bien). */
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

    /* ------------------------------ Helpers ---------------------------- */

    public function isAdmin(): bool
    {
        return $this->hasRole(self::ROLE_ADMIN);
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
