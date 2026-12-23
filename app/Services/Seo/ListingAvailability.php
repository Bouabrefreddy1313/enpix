<?php

namespace App\Services\Seo;

use App\Enums\PropertyStatus;
use App\Models\Property;
use App\Models\User;

/**
 * Que faire d'une URL d'annonce selon l'état de l'annonce (très important pour le SEO) :
 *   - publiée                          → affichée ;
 *   - louée depuis moins de 60 jours   → affichée (bandeau « loué » + logements similaires), noindex ;
 *   - louée depuis plus longtemps,
 *     retirée, archivée, refusée…      → 301 vers la page commune / type si elle a été publiée,
 *                                        410 Gone si elle ne l'a jamais été ;
 *   - le propriétaire et l'admin voient toujours l'aperçu.
 * Jamais de 404 sur une ancienne annonce.
 */
final class ListingAvailability
{
    public const SHOW = 'show';

    public const REDIRECT = 'redirect';

    public const GONE = 'gone';

    /** @return array{0: string, 1: ?string} [décision, URL de redirection] */
    public static function decide(Property $property, ?User $viewer = null): array
    {
        $canPreview = $viewer && ($viewer->isAdmin() || $property->isOwnedBy($viewer));

        if (! $property->trashed()) {
            if ($property->isPubliclyVisible()) {
                return [self::SHOW, null];
            }

            if ($property->status === PropertyStatus::Loue && ! $property->ownerIsSuspended() && self::stillShownAsRented($property)) {
                return [self::SHOW, null];
            }

            if ($canPreview) {
                return [self::SHOW, null];
            }
        }

        if ($property->published_at === null) {
            return [self::GONE, null];
        }

        return [self::REDIRECT, self::fallbackUrl($property)];
    }

    public static function stillShownAsRented(Property $property): bool
    {
        $since = $property->rented_at ?? $property->updated_at;

        return $since !== null && $since->gt(now()->subDays((int) config('location.rented_retention_days', 60)));
    }

    /** Page de location la plus proche : commune + type (+ pièces si elle a des annonces), sinon commune, sinon /location. */
    public static function fallbackUrl(Property $property): string
    {
        $landing = LandingPage::forProperty($property, withRooms: false);

        if ($landing->communeSlug && $landing->type) {
            return $landing->url();
        }

        return $landing->communeSlug ? (new LandingPage($landing->communeSlug))->url() : url('/location');
    }
}
