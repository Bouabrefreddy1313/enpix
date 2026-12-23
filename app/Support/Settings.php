<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Paramètres du site modifiables dans Admin → Paramètres (SEO, réseaux sociaux, coordonnées de l'agence).
 * Une seule requête, mise en cache ; valeurs par défaut ci-dessous (et config/immo.php).
 *
 *   Settings::get('agency.phone')
 */
final class Settings
{
    public const CACHE_KEY = 'site:settings';

    /** @return array<string, mixed> valeurs par défaut (clé => valeur) */
    public static function defaults(): array
    {
        return [
            // SEO
            'seo.site_name' => config('app.name', 'EnPix'),
            'seo.default_title' => 'Location de logements à Abidjan, annonces vérifiées',
            'seo.default_description' => 'Trouvez votre logement à louer à Abidjan : studios, chambres salon, appartements, villas. Annonces vérifiées, loyer et coût d\'entrée affichés.',
            'seo.og_image' => '/icons/icon-512.png',
            'seo.google_verification' => null,
            'seo.bing_verification' => null,
            // Réseaux sociaux
            'social.facebook' => null,
            'social.instagram' => null,
            'social.tiktok' => null,
            // Agence (identiques partout : pied de page, page Contact, données structurées)
            'agency.name' => config('app.name', 'EnPix'),
            'agency.phone' => config('immo.phone'),
            'agency.whatsapp' => config('immo.whatsapp'),
            'agency.email' => config('mail.from.address'),
            'agency.street' => null,
            'agency.district' => null,
            'agency.city' => 'Abidjan',
            'agency.country' => 'CI',
            'agency.latitude' => null,
            'agency.longitude' => null,
            'agency.hours' => null,
            'agency.horaires' => null, // [1 => ['08:00', '18:00'], …, 7 => null] (App\Support\OpeningHours) // ex. « Lundi au vendredi : 8 h – 18 h » (Admin → Paramètres)
            // Offre EnPix (logements gérés par l'agence uniquement) — lue par tous les textes, badges et calculs
            'offre.frais_agence_pourcentage' => 30,   // % d'un mois de loyer
            'offre.frais_agence_marche_mois' => 1,    // référence du marché : 1 mois de loyer
            'offre.visite_prix_premiere' => 2000,
            'offre.visite_prix_suivante' => 1000,
            'offre.visite_prix_marche' => 5000,       // par maison visitée, en général ailleurs
            'offre.caution_mois_defaut' => 2,
            'offre.avance_mois_defaut' => 2,
            'offre.afficher_compteur' => false,       // « Déjà X FCFA économisés » sur l'accueil
            'offre.barre_annonce' => true,            // barre fine en haut du site
        ];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();

        return array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '' ? $all[$key] : ($default ?? self::defaults()[$key] ?? null);
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            $stored = rescue(fn () => Schema::hasTable('settings') ? Setting::query()->pluck('value', 'key')->all() : [], [], report: false);

            return array_merge(self::defaults(), array_filter($stored, fn ($v) => $v !== null && $v !== ''));
        });
    }

    /** @param  array<string, mixed>  $values */
    public static function put(array $values): void
    {
        foreach ($values as $key => $value) {
            if (! array_key_exists($key, self::defaults())) {
                continue;
            }

            Setting::query()->updateOrCreate(['key' => $key], ['value' => is_string($value) ? trim($value) : $value]);
        }

        Cache::forget(self::CACHE_KEY);
    }

    /** Numéro au format E.164 pour les liens tel: et schema.org. */
    public static function phoneE164(): string
    {
        return PhoneNumber::e164((string) self::get('agency.phone'));
    }

    /** Liens sociaux renseignés (sameAs), y compris WhatsApp. */
    public static function socialLinks(): array
    {
        return array_values(array_filter([
            self::get('social.facebook'),
            self::get('social.instagram'),
            self::get('social.tiktok'),
            self::get('agency.whatsapp') ? 'https://wa.me/'.preg_replace('/\D/', '', (string) self::get('agency.whatsapp')) : null,
        ]));
    }
}
