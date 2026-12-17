<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Deux circuits de messagerie séparés : l'admin est TOUJOURS l'intermédiaire.
 * Un client et un vendeur ne communiquent jamais directement.
 */
enum ConversationType: string
{
    use HasOptions;

    /** Client (locataire / acheteur) ↔ admin, à propos d'un bien. */
    case ClientAdmin = 'client_admin';

    /** Vendeur ↔ admin, en général (support) ou à propos d'une de ses annonces. */
    case VendeurAdmin = 'vendeur_admin';

    public function label(): string
    {
        return match ($this) {
            self::ClientAdmin => 'Clients',
            self::VendeurAdmin => 'Vendeurs',
        };
    }
}
