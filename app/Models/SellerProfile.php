<?php

namespace App\Models;

use App\Enums\SellerType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Profil d'un vendeur. Visible par l'admin et par le vendeur lui-même, JAMAIS par les clients.
 * notes_admin : notes privées de l'admin (jamais montrées au vendeur).
 */
class SellerProfile extends Model
{
    /** @use HasFactory<\Database\Factories\SellerProfileFactory> */
    use HasFactory;

    /** Champs modifiables par le vendeur (is_verified, notes_admin, suspended_at : admin uniquement). */
    protected $fillable = [
        'type',
        'agency_name',
        'commune',
        'whatsapp',
    ];

    protected $attributes = [
        'type' => 'particulier',
        'is_verified' => false,
    ];

    protected function casts(): array
    {
        return [
            'type' => SellerType::class,
            'is_verified' => 'boolean',
            'suspended_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** Nom affiché à l'admin : agence ou nom du particulier. */
    public function displayName(): string
    {
        if ($this->type === SellerType::Agence && filled($this->agency_name)) {
            return $this->agency_name;
        }

        // Sans chargement paresseux : relation déjà chargée, sinon lecture directe du nom
        return (string) ($this->relationLoaded('user') ? $this->user?->name : $this->user()->value('name'));
    }
}
