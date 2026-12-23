<?php

namespace App\Livewire\Pages;

use App\Services\Seo\SchemaBuilder;
use App\Services\Seo\SeoService;
use App\Support\Offre;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** /nos-avantages — la promesse EnPix : frais d'agence réduits, visites à petit prix (montants des paramètres). */
#[Layout('layouts::app-mobile')]
class AdvantagesPage extends Component
{
    /** @return list<array{q: string, a: string}> */
    public static function faq(): array
    {
        $pct = Offre::pourcentageTexte();

        return [
            [
                'q' => 'Y a-t-il des frais cachés ?',
                'a' => 'Non. Sur chaque logement géré par EnPix, le coût d\'entrée affiché détaille la caution, l\'avance et les frais d\'agence ('.$pct.' d\'un mois de loyer). '
                    .'Les visites sont facturées '.Offre::fcfa(Offre::visitePremiere()).' pour la première maison, puis '.Offre::fcfa(Offre::visiteSuivante()).' par maison suivante.',
            ],
            [
                'q' => 'Les visites sont-elles remboursées ?',
                'a' => 'Le prix de la visite couvre l\'organisation et l\'accompagnement par notre équipe sur place. Pour toute question sur une visite déjà payée, écrivez-nous dans l\'application.',
            ],
            [
                'q' => 'Pourquoi certaines annonces n\'ont pas l\'avantage ?',
                'a' => 'Seuls les logements gérés par EnPix bénéficient des frais d\'agence à '.$pct.' et des visites à petit prix. Les annonces déposées par des propriétaires ou des vendeurs indépendants gardent leurs propres conditions, indiquées sur l\'annonce.',
            ],
            [
                'q' => 'Comment reconnaître un logement EnPix ?',
                'a' => 'Il porte la mention « Géré par EnPix » et les badges « Frais d\'agence -'.Offre::reduction().' % » ou « Visite '.Offre::fcfa(Offre::visitePremiere(), true).' ». Le filtre « Avantages EnPix uniquement » de la recherche les affiche directement.',
            ],
        ];
    }

    public function render(SeoService $seo, SchemaBuilder $schema)
    {
        $data = $seo->page(
            'Frais d\'agence réduits à '.Offre::pourcentageTexte().' – Location à Abidjan',
            'Chez EnPix, les frais d\'agence sont de '.Offre::pourcentageTexte().' d\'un mois de loyer au lieu d\''.Offre::moisMarcheTexte().', et la visite commence à '.Offre::fcfa(Offre::visitePremiere()).'. Calculez votre économie.',
            '/nos-avantages',
        )->addSchema($schema->faq(self::faq()));

        return view('livewire.pages.advantages', ['faq' => self::faq()])->layoutData(['seoData' => $data]);
    }
}
