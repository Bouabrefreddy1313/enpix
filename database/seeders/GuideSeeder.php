<?php

namespace Database\Seeders;

use App\Models\Guide;
use Illuminate\Database\Seeder;

/**
 * 6 guides de départ, en BROUILLON (non publiés, non indexés) : structure, plan détaillé et introduction.
 * Aucun chiffre de loi ni montant : chaque information à confirmer est signalée par [À VÉRIFIER].
 * Idempotent : un guide déjà présent (même slug) n'est jamais écrasé.
 *
 *   php artisan db:seed --class=GuideSeeder
 */
class GuideSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->guides() as $guide) {
            Guide::query()->withTrashed()->firstOrCreate(['slug' => $guide['slug']], $guide + ['status' => 'brouillon']);
        }
    }

    /** @return list<array<string, mixed>> */
    private function guides(): array
    {
        return [
            [
                'title' => 'Louer à Cocody : quartiers, loyers moyens et conseils',
                'slug' => 'louer-a-cocody-quartiers-loyers-conseils',
                'category' => 'quartiers',
                'excerpt' => 'Riviera, Angré, Deux-Plateaux, II Plateaux, Blockhaus… Comment choisir son quartier à Cocody, à quoi s\'attendre côté loyer et quoi vérifier avant de signer.',
                'related_paths' => ['/location/cocody', '/location/cocody/appartement', '/location/cocody/studio', '/location/cocody/villa'],
                'body' => <<<'MD'
Cocody est souvent la première commune citée quand on cherche à louer à Abidjan : quartiers résidentiels, écoles, universités, commerces. Mais d'un quartier à l'autre, l'ambiance, l'accès et le budget changent beaucoup. Ce guide vous aide à cibler le bon quartier et à préparer votre visite.

## Les principaux quartiers de Cocody

### Riviera (1 à 4, Palmeraie, Bonoumin…)
- Profil : [À VÉRIFIER : résidentiel, familles, accès]
- Points forts : [À VÉRIFIER]
- Points de vigilance : [À VÉRIFIER : circulation aux heures de pointe]

### Angré (tranches, Château, Star…)
- Profil : [À VÉRIFIER]
- Points forts : [À VÉRIFIER]
- Points de vigilance : [À VÉRIFIER]

### Deux-Plateaux et Vallon
- Profil : [À VÉRIFIER]
- Points forts / vigilance : [À VÉRIFIER]

### Autres quartiers à présenter
- Blockhaus, Danga, Cocody Centre, Mpouto, Faya : [À VÉRIFIER : un paragraphe par quartier]

## Les loyers à Cocody

Les loyers affichés sur EnPix pour Cocody sont visibles en temps réel sur la page [Location à Cocody](/location/cocody) (fourchette et moyenne calculées à partir des annonces en ligne).

- Studio : [À VÉRIFIER : fourchette observée]
- Appartement 2 pièces : [À VÉRIFIER]
- Appartement 3 pièces : [À VÉRIFIER]
- Villa : [À VÉRIFIER]

> Ne reprenez ici que des fourchettes constatées sur de vraies annonces, avec la date de constat.

## Le coût d'entrée

Caution, avance et frais d'agence : voir notre guide [Caution, avance, frais d'agence](/guide/caution-avance-frais-agence-cout-entree-location-abidjan). Pratiques habituelles à Cocody : [À VÉRIFIER].

## Transports et accès

- Axes principaux : [À VÉRIFIER]
- Temps de trajet vers le Plateau aux heures de pointe : [À VÉRIFIER]

## Nos conseils avant de signer

1. Visitez à différentes heures (circulation, bruit).
2. Vérifiez les compteurs (individuels ou partagés) et l'état des installations.
3. Demandez le détail écrit du coût d'entrée.
4. [À VÉRIFIER : conseil spécifique à Cocody]

## Voir les logements à Cocody

- [Appartements à louer à Cocody](/location/cocody/appartement)
- [Studios à louer à Cocody](/location/cocody/studio)
- [Villas à louer à Cocody](/location/cocody/villa)
MD,
            ],
            [
                'title' => 'Louer à Yopougon : le guide des quartiers',
                'slug' => 'louer-a-yopougon-guide-des-quartiers',
                'category' => 'quartiers',
                'excerpt' => 'Yopougon est la plus grande commune d\'Abidjan. Quartiers, types de logements les plus courants, accès et conseils pour bien louer.',
                'related_paths' => ['/location/yopougon', '/location/yopougon/studio', '/location/yopougon/chambre-salon', '/location/yopougon/appartement'],
                'body' => <<<'MD'
Yopougon offre un très large choix de logements, du studio à la maison basse, avec des loyers souvent plus accessibles que dans d'autres communes [À VÉRIFIER]. Encore faut-il savoir où chercher : voici les quartiers à connaître et les points à vérifier.

## Les quartiers de Yopougon

### Selmer, Niangon, Maroc, Toits Rouges, Sideci, Ananeraie…
Pour chaque quartier : profil, accès, commodités, points de vigilance.
- Selmer : [À VÉRIFIER]
- Niangon (Nord, Sud, Lokoa) : [À VÉRIFIER]
- Maroc : [À VÉRIFIER]
- Toits Rouges : [À VÉRIFIER]
- Sideci : [À VÉRIFIER]
- Ananeraie, Port-Bouët 2, Wassakara, Bel Air… : [À VÉRIFIER]

## Quels logements trouve-t-on à Yopougon ?

- Chambre salon et studio : [À VÉRIFIER : fréquence, configuration courante]
- Appartements 2 et 3 pièces : [À VÉRIFIER]
- Maisons basses en cour commune : [À VÉRIFIER]

Les loyers réels du moment sont affichés sur [Location à Yopougon](/location/yopougon).

## Compteurs, eau et cour commune

Beaucoup de logements partagent une cour : vérifiez si les compteurs d'électricité et d'eau sont individuels ou partagés, et comment les factures sont réparties. Voir [Compteur individuel ou partagé](/guide/compteur-individuel-ou-partage-ce-qu-il-faut-verifier).

## Transports

- Axes et gares : [À VÉRIFIER]
- Accès vers le Plateau et Adjamé : [À VÉRIFIER]

## Nos conseils

1. Visitez de jour et en soirée.
2. Vérifiez l'accès en saison des pluies [À VÉRIFIER : zones concernées].
3. Faites préciser par écrit caution, avance et frais d'agence.

## Voir les logements à Yopougon

- [Studios à louer à Yopougon](/location/yopougon/studio)
- [Chambres salon à louer à Yopougon](/location/yopougon/chambre-salon)
- [Appartements à louer à Yopougon](/location/yopougon/appartement)
MD,
            ],
            [
                'title' => 'Caution, avance, frais d\'agence : comprendre le coût d\'entrée d\'une location à Abidjan',
                'slug' => 'caution-avance-frais-agence-cout-entree-location-abidjan',
                'category' => 'demarches',
                'excerpt' => 'Avant d\'entrer dans un logement, il faut souvent verser plusieurs mois de loyer. Ce que recouvrent la caution, l\'avance et les frais d\'agence, et comment les calculer.',
                'related_paths' => ['/location'],
                'body' => <<<'MD'
« Combien faut-il pour entrer ? » C'est souvent la première question des locataires à Abidjan. Au-delà du loyer mensuel, le propriétaire ou l'agence demande généralement une caution, une avance sur loyer et parfois des frais d'agence. Sur EnPix, ce total est calculé et affiché sur chaque annonce (« Pour entrer : … FCFA »).

## La caution

- Définition : somme versée en garantie, restituée en fin de bail [À VÉRIFIER : conditions de restitution, état des lieux].
- Nombre de mois habituellement demandé : [À VÉRIFIER]
- Ce que dit la réglementation : [À VÉRIFIER : texte de loi et plafond éventuel — ne rien affirmer sans source officielle]

## L'avance sur loyer

- Définition : loyers payés d'avance, consommés mois après mois.
- Pratiques courantes : [À VÉRIFIER]
- Réglementation : [À VÉRIFIER]

## Les frais d'agence

- Qui les paie, à quel moment : [À VÉRIFIER]
- Montant : en mois de loyer ou somme fixe [À VÉRIFIER : pratique et réglementation]

## Calculer le coût d'entrée : exemple

Exemple de calcul (chiffres d'illustration à remplacer par un cas réel) :
- Loyer : [À VÉRIFIER] FCFA
- Caution : [À VÉRIFIER] mois
- Avance : [À VÉRIFIER] mois
- Frais d'agence : [À VÉRIFIER]
- Total pour entrer : [À VÉRIFIER]

## Se protéger

1. Ne versez rien avant d'avoir visité.
2. Exigez un reçu pour chaque somme et un contrat écrit.
3. Faites un état des lieux d'entrée, avec photos.
4. [À VÉRIFIER : recours en cas de litige]

## Trouver un logement selon votre budget d'entrée

Sur [la page Location](/location), utilisez le filtre « Coût d'entrée maximum » ou le tri « Le moins cher pour entrer ».
MD,
            ],
            [
                'title' => 'Visiter un logement à Abidjan : la checklist avant de signer',
                'slug' => 'visiter-un-logement-a-abidjan-checklist',
                'category' => 'conseils',
                'excerpt' => 'Eau, électricité, humidité, sécurité, voisinage, documents : tout ce qu\'il faut vérifier pendant la visite d\'un appartement ou d\'une maison à louer.',
                'related_paths' => ['/location'],
                'body' => <<<'MD'
Une visite bien préparée évite la plupart des mauvaises surprises. Imprimez ou gardez cette checklist sur votre téléphone pendant la visite.

## Avant la visite

- Préparez vos questions (coût d'entrée, charges, compteurs, durée du bail).
- Demandez à visiter de jour.
- Ne versez jamais d'argent avant la visite.

## Pendant la visite : le logement

- [ ] Eau : pression, coupures fréquentes ? [À VÉRIFIER : questions à poser]
- [ ] Électricité : compteur individuel, partagé ou prépayé ? Prises, disjoncteur.
- [ ] Humidité, infiltrations, état des plafonds après la pluie.
- [ ] Douche et toilettes : internes ou externes, évacuation.
- [ ] Cuisine : interne ou externe, installation pour le gaz.
- [ ] Fenêtres, portes, serrures, moustiquaires.

## Pendant la visite : l'environnement

- [ ] Accès en voiture et en saison des pluies.
- [ ] Sécurité : gardien, clôture, portail, éclairage.
- [ ] Bruit (maquis, axes, lieux de culte) aux différentes heures.
- [ ] Commerces, transports, écoles à proximité.

## Les documents

- [ ] Identité du bailleur et preuve qu'il peut louer [À VÉRIFIER : documents à demander]
- [ ] Contrat de bail écrit.
- [ ] Reçus pour chaque versement.
- [ ] État des lieux d'entrée signé, avec photos.

## Après la visite

Comparez plusieurs logements sur EnPix et posez vos questions directement depuis l'annonce : « Le logement est-il toujours disponible ? », « Peut-on visiter cette semaine ? ».
MD,
            ],
            [
                'title' => 'Studio, chambre salon ou 2 pièces : que choisir selon son budget ?',
                'slug' => 'studio-chambre-salon-ou-2-pieces-que-choisir',
                'category' => 'conseils',
                'excerpt' => 'Différences entre studio, chambre salon et appartement 2 pièces, avantages, inconvénients et budget à prévoir pour faire le bon choix.',
                'related_paths' => ['/location/studio', '/location/chambre-salon', '/location/appartement-2-pieces'],
                'body' => <<<'MD'
À Abidjan, les petites surfaces portent des noms qui prêtent parfois à confusion. Studio, chambre salon, 2 pièces : voici comment les distinguer et choisir selon votre budget et votre mode de vie.

## Le studio

- Définition : une pièce principale avec coin cuisine et salle d'eau [À VÉRIFIER : usage local du terme].
- Pour qui : [À VÉRIFIER]
- Budget : voir les loyers du moment sur [Studios à louer](/location/studio).

## La chambre salon

- Définition : une chambre et un salon séparés [À VÉRIFIER : configuration courante, cour commune ou non].
- Pour qui : [À VÉRIFIER]
- Budget : [Chambres salon à louer](/location/chambre-salon).

## L'appartement 2 pièces

- Définition et différence avec la chambre salon : [À VÉRIFIER]
- Budget : [Appartements 2 pièces à louer](/location/appartement-2-pieces).

## Comparer : tableau récapitulatif

| | Studio | Chambre salon | 2 pièces |
|---|---|---|---|
| Pièces | [À VÉRIFIER] | [À VÉRIFIER] | [À VÉRIFIER] |
| Intimité | [À VÉRIFIER] | [À VÉRIFIER] | [À VÉRIFIER] |
| Coût d'entrée | voir l'annonce | voir l'annonce | voir l'annonce |

## Le vrai budget : loyer + coût d'entrée + charges

Pensez au coût d'entrée (caution, avance, frais d'agence) et aux charges (eau, électricité, gardiennage) [À VÉRIFIER : postes de charges courants].

## Nos conseils

1. Filtrez par coût d'entrée maximum sur EnPix.
2. Vérifiez si les compteurs sont individuels.
3. Visitez plusieurs types avant de décider.
MD,
            ],
            [
                'title' => 'Compteur individuel ou partagé : ce qu\'il faut vérifier',
                'slug' => 'compteur-individuel-ou-partage-ce-qu-il-faut-verifier',
                'category' => 'conseils',
                'excerpt' => 'Électricité et eau : compteur individuel, partagé ou prépayé ? Les différences, les risques de litige et les questions à poser avant de louer.',
                'related_paths' => ['/location/chambre-salon', '/location/studio'],
                'body' => <<<'MD'
Le type de compteur change beaucoup la vie d'un locataire : facture claire ou partage parfois source de conflits. Sur EnPix, chaque annonce précise le type de compteur d'électricité et d'eau quand le propriétaire l'a indiqué.

## Les types de compteurs d'électricité

### Compteur individuel
- Fonctionnement : [À VÉRIFIER]
- Avantages : facture à votre nom [À VÉRIFIER : démarches de mise au nom du locataire]

### Compteur partagé
- Fonctionnement : un compteur pour plusieurs logements, facture répartie.
- Risques : [À VÉRIFIER : clés de répartition courantes, litiges]

### Compteur prépayé
- Fonctionnement : [À VÉRIFIER : recharge, fournisseur]
- Avantages et limites : [À VÉRIFIER]

## Le compteur d'eau

- Individuel ou partagé : [À VÉRIFIER]
- Forage, citerne : [À VÉRIFIER]

## Questions à poser avant de signer

1. Le compteur est-il individuel, partagé ou prépayé ?
2. Les factures précédentes sont-elles réglées ? [À VÉRIFIER : comment le vérifier]
3. Comment la facture est-elle répartie en cas de compteur partagé ?
4. Qui fait les démarches de transfert ? [À VÉRIFIER]

## Trouver un logement avec compteur individuel

Sur [la page Location](/location), activez le filtre « Compteur d'électricité individuel ».
MD,
            ],
        ];
    }
}
