<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Cycle de vie d'une annonce.
 *
 * Vendeur : brouillon → (soumettre) en_attente → publie | refuse | a_corriger (→ resoumettre)
 * Admin   : crée directement en "publie".
 * Seul "publie" est visible publiquement. Le vendeur peut passer lui-même son annonce en loue / vendu.
 */
enum PropertyStatus: string
{
    use HasOptions;

    case Brouillon = 'brouillon';
    case EnAttente = 'en_attente';
    case ACorriger = 'a_corriger';
    case Refuse = 'refuse';
    case Publie = 'publie';
    case Reserve = 'reserve';
    case Loue = 'loue';
    case Vendu = 'vendu';

    public function label(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::EnAttente => 'En attente de validation',
            self::ACorriger => 'À corriger',
            self::Refuse => 'Refusée',
            self::Publie => 'Publié',
            self::Reserve => 'Réservé',
            self::Loue => 'Loué',
            self::Vendu => 'Vendu',
        };
    }

    /** Libellé court (badges, onglets). */
    public function shortLabel(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Publie => 'En ligne',
            default => $this->label(),
        };
    }

    /** Variante du composant <x-badge>. */
    public function badge(): string
    {
        return match ($this) {
            self::Brouillon => 'neutral',
            self::EnAttente => 'primary',
            self::ACorriger, self::Reserve => 'warning',
            self::Publie => 'success',
            self::Refuse, self::Loue, self::Vendu => 'danger',
        };
    }

    /** Le vendeur peut-il (re)soumettre l'annonce à la validation ? */
    public function isSubmittable(): bool
    {
        return in_array($this, [self::Brouillon, self::ACorriger, self::Refuse], true);
    }

    /** Le vendeur peut-il modifier l'annonce ? (en attente : verrouillée pendant l'examen) */
    public function isEditableBySeller(): bool
    {
        return in_array($this, [self::Brouillon, self::ACorriger, self::Refuse, self::Publie, self::Reserve], true);
    }

    /** Statuts que le vendeur peut choisir lui-même, sans validation. */
    public static function sellerClosable(): array
    {
        return [self::Loue, self::Vendu];
    }

    /** Statuts de la file de modération. */
    public static function moderation(): array
    {
        return [self::EnAttente, self::ACorriger, self::Refuse];
    }
}
