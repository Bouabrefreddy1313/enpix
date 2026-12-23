<?php

namespace App\Support;

/**
 * Promesse commerciale EnPix : frais d'agence réduits et visites à petit prix, sur les logements gérés
 * par l'agence. Toutes les valeurs viennent des paramètres (Admin → Paramètres → Offre EnPix) :
 * aucun chiffre en dur dans les vues.
 *
 *   Offre::pourcentage()       30
 *   Offre::reduction()         70   (« Frais d'agence -70 % »)
 *   Offre::visites(3)          4000 (2 000 + 1 000 + 1 000)
 *   Offre::visitesMarche(3)    15000
 */
final class Offre
{
    public static function pourcentage(): float
    {
        return max(0, min(100, (float) Settings::get('offre.frais_agence_pourcentage')));
    }

    public static function moisMarche(): float
    {
        return max(0.1, (float) Settings::get('offre.frais_agence_marche_mois'));
    }

    public static function visitePremiere(): int
    {
        return (int) Settings::get('offre.visite_prix_premiere');
    }

    public static function visiteSuivante(): int
    {
        return (int) Settings::get('offre.visite_prix_suivante');
    }

    public static function visiteMarche(): int
    {
        return (int) Settings::get('offre.visite_prix_marche');
    }

    public static function cautionDefaut(): int
    {
        return (int) Settings::get('offre.caution_mois_defaut');
    }

    public static function avanceDefaut(): int
    {
        return (int) Settings::get('offre.avance_mois_defaut');
    }

    /** Arrondi des montants calculés (à la centaine de francs). */
    public static function arrondi(float $montant): int
    {
        return (int) (round($montant / 100) * 100);
    }

    /** Frais d'agence EnPix pour un loyer : loyer × 30 %. */
    public static function fraisAgence(int $loyer): int
    {
        return self::arrondi($loyer * self::pourcentage() / 100);
    }

    /** Frais d'agence habituels ailleurs : loyer × 1 mois. */
    public static function fraisAgenceMarche(int $loyer): int
    {
        return self::arrondi($loyer * self::moisMarche());
    }

    /** Réduction affichée sur les badges : 70 pour « -70 % ». */
    public static function reduction(): int
    {
        return (int) round((1 - self::pourcentage() / 100 / self::moisMarche()) * 100);
    }

    /** Prix de N visites chez EnPix (la première, puis les suivantes). */
    public static function visites(int $n): int
    {
        return $n <= 0 ? 0 : self::visitePremiere() + ($n - 1) * self::visiteSuivante();
    }

    public static function visitesMarche(int $n): int
    {
        return max(0, $n) * self::visiteMarche();
    }

    /** « 30 % » (« 27,5 % » si décimal). */
    public static function pourcentageTexte(): string
    {
        $p = self::pourcentage();

        return (fmod($p, 1.0) === 0.0 ? (string) (int) $p : str_replace('.', ',', (string) $p)).' %';
    }

    /** « un mois » / « 2 mois » (référence du marché). */
    public static function moisMarcheTexte(): string
    {
        $m = self::moisMarche();

        return $m == 1 ? 'un mois' : str_replace('.', ',', (string) $m).' mois';
    }

    /** Montant « 130 000 FCFA » (espace insécable) ; court : « 130 000 F ». */
    public static function fcfa(int|float|null $montant, bool $court = false): string
    {
        return number_format((int) $montant, 0, ',', "\u{00A0}")."\u{00A0}".($court ? 'F' : 'FCFA');
    }

    /**
     * Valeurs pour le JavaScript (calculateur, aperçus) : mêmes règles qu'en PHP.
     *
     * @return array<string, float|int>
     */
    public static function pourJs(): array
    {
        return [
            'pourcentage' => self::pourcentage(),
            'moisMarche' => self::moisMarche(),
            'visitePremiere' => self::visitePremiere(),
            'visiteSuivante' => self::visiteSuivante(),
            'visiteMarche' => self::visiteMarche(),
            'caution' => self::cautionDefaut(),
            'avance' => self::avanceDefaut(),
        ];
    }
}
