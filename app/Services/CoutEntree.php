<?php

namespace App\Services;

use App\Enums\AgencyFeeType;
use App\Models\Property;
use App\Support\Offre;

/**
 * Coût d'entrée d'une location : loyer × (caution + avance) + frais d'agence.
 *
 *  - Annonce avec l'offre « frais réduits » (logements gérés par EnPix) : frais d'agence = loyer × 30 %
 *    (paramètre), mois de caution / d'avance par défaut s'ils ne sont pas saisis, et calcul de l'économie
 *    par rapport aux frais habituels (loyer × 1 mois).
 *  - Sinon (annonces vendeurs, ou admin sans l'option) : frais d'agence saisis sur l'annonce, aucune comparaison.
 */
final class CoutEntree
{
    /**
     * @return array{
     *     lines: list<array{label: string, amount: int, market?: int}>,
     *     total: ?int, agency_fee: ?int, reduced: bool,
     *     market_agency_fee: ?int, market_total: ?int, savings: ?int
     * }
     */
    public static function pour(Property $p): array
    {
        $empty = ['lines' => [], 'total' => null, 'agency_fee' => null, 'reduced' => false, 'market_agency_fee' => null, 'market_total' => null, 'savings' => null];
        $loyer = (int) $p->price;

        if ($p->isShortStay() || $loyer <= 0) {
            return $empty;
        }

        $reduced = (bool) $p->offre_frais_reduits;
        $caution = $p->deposit_months ?? ($reduced ? Offre::cautionDefaut() : null);
        $avance = $p->advance_months ?? ($reduced ? Offre::avanceDefaut() : null);

        if ($reduced) {
            $fees = Offre::fraisAgence($loyer);
            $feeLabel = 'Frais d\'agence ('.Offre::pourcentageTexte().' d\'un mois)';
        } elseif ($p->agency_fee) {
            $fees = $p->agency_fee_type === AgencyFeeType::Mois ? $loyer * (int) $p->agency_fee : (int) $p->agency_fee;
            $feeLabel = $p->agency_fee_type === AgencyFeeType::Mois ? 'Frais d\'agence : '.$p->agency_fee.' mois' : 'Frais d\'agence';
        } else {
            $fees = null;
        }

        if ($caution === null && $avance === null && $fees === null) {
            return $empty;
        }

        $lines = [];
        if ($caution) {
            $lines[] = ['label' => 'Caution : '.$caution.' mois', 'amount' => $loyer * $caution];
        }
        if ($avance) {
            $lines[] = ['label' => 'Avance : '.$avance.' mois', 'amount' => $loyer * $avance];
        }
        if ($fees !== null) {
            $lines[] = ['label' => $feeLabel, 'amount' => $fees] + ($reduced ? ['market' => Offre::fraisAgenceMarche($loyer)] : []);
        }

        $total = array_sum(array_column($lines, 'amount'));
        $market = $reduced ? Offre::fraisAgenceMarche($loyer) : null;

        return [
            'lines' => $lines,
            'total' => $total,
            'agency_fee' => $fees,
            'reduced' => $reduced,
            'market_agency_fee' => $market,
            'market_total' => $reduced ? $total - $fees + $market : null,
            'savings' => $reduced ? max(0, $market - $fees) : null,
        ];
    }
}
