<?php

namespace App\Services\Seo;

use App\Enums\PropertyType;
use App\Models\Property;
use App\Models\SeoPage;
use Illuminate\Support\Facades\Cache;

/**
 * Contenu d'une page de location : statistiques (annonces, fourchette de loyer, coût d'entrée),
 * texte d'introduction et FAQ par défaut, indexabilité.
 *
 * Les textes par défaut sont construits à partir de modèles VARIÉS (choisis selon la page) et des seules
 * données réelles du site : aucun chiffre inventé. L'admin peut tout réécrire (Admin → SEO → Pages).
 */
final class LandingContent
{
    public function __construct(public readonly LandingPage $page) {}

    /**
     * @return array{count: int, min: ?int, max: ?int, avg: ?int, entry_min: ?int, entry_max: ?int}
     */
    public function stats(): array
    {
        return Cache::remember('landing:stats:'.$this->page->path(), 600, function () {
            $base = fn () => Property::query()->published()->filter($this->page->filters());

            $rents = $base()->where('lease_duration', 'longue_duree')->where('price', '>', 0);
            $entry = $base()->whereNotNull('entry_cost');

            return [
                'count' => $base()->count(),
                'min' => ($v = (clone $rents)->min('price')) ? (int) $v : null,
                'max' => ($v = (clone $rents)->max('price')) ? (int) $v : null,
                'avg' => ($v = (clone $rents)->avg('price')) ? (int) (round($v / 5000) * 5000) : null,
                'entry_min' => ($v = (clone $entry)->min('entry_cost')) ? (int) $v : null,
                'entry_max' => ($v = (clone $entry)->max('entry_cost')) ? (int) $v : null,
                // Logements gérés par EnPix avec frais d'agence réduits
                'offers' => $base()->where('offre_frais_reduits', true)->count(),
            ];
        });
    }

    public static function flush(): void
    {
        foreach (LandingPage::all() as $page) {
            Cache::forget('landing:stats:'.$page->path());
        }
    }

    private ?SeoPage $custom = null;

    private bool $customLoaded = false;

    /** Textes rédigés par l'admin pour cette page (une requête, mémorisée). */
    public function custom(): ?SeoPage
    {
        if (! $this->customLoaded) {
            $this->custom = SeoPage::forPath($this->page->path());
            $this->customLoaded = true;
        }

        return $this->custom;
    }

    /**
     * Indexable si : réglage forcé par l'admin, ou au moins N annonces disponibles, ou un vrai texte rédigé.
     * Sinon "noindex, follow" et retrait du sitemap (pas de pages vides indexées).
     */
    public function indexable(): bool
    {
        $custom = $this->custom();

        if ($custom?->index !== null) {
            return $custom->index;
        }

        return $this->page->isRoot()
            || $this->stats()['count'] >= (int) config('location.landing_min_listings', 3)
            || (bool) $custom?->hasWrittenContent()
            || mb_strlen((string) $this->neighborhood()?->description) >= 300;
    }

    /** Fiche du quartier (page /location/{commune}/{quartier}) : contenu unique affiché sous l'introduction. */
    public function neighborhood(): ?\App\Models\Neighborhood
    {
        return $this->page->quartier ? \App\Models\Neighborhood::for($this->page->communeName(), $this->page->quartier) : null;
    }

    public function h1(): string
    {
        return $this->custom()?->h1 ?: $this->page->h1();
    }

    /** Titre (≤ 60 caractères avec la marque) : « Appartements 3 pièces à louer à Cocody | EnPix ». */
    public function title(): string
    {
        if ($title = $this->custom()?->title) {
            return $title;
        }

        $count = $this->stats()['count'];

        return $this->page->h1().($count >= 3 ? ' – '.$count.' annonces' : '');
    }

    public function metaDescription(): string
    {
        if ($desc = $this->custom()?->meta_description) {
            return $desc;
        }

        $s = $this->stats();
        $subject = mb_strtolower($this->page->subject());
        $range = $s['min'] && $s['max'] && $s['min'] !== $s['max']
            ? ' de '.$this->money($s['min']).' à '.$this->money($s['max']).' par mois'
            : ($s['min'] ? ' à partir de '.$this->money($s['min']).' par mois' : '');

        $offer = ($s['offers'] ?? 0) > 0 ? ' Frais d\'agence à '.\App\Support\Offre::pourcentageTexte().' sur les logements EnPix.' : '';

        return ($s['count'] ? $s['count'].' '.$subject.' à louer '.$this->place() : ucfirst($subject).' à louer '.$this->place())
            .$range.'.'.$offer.' Annonces vérifiées, coût d\'entrée affiché.';
    }

    /** Texte d'introduction (rédigé par l'admin, sinon généré). */
    public function intro(): string
    {
        if ($intro = $this->custom()?->intro) {
            return $intro;
        }

        $s = $this->stats();
        $subject = mb_strtolower($this->page->subject());
        $place = $this->place();
        $count = $s['count'];
        $range = $s['min'] && $s['max'] && $s['min'] !== $s['max']
            ? 'Les loyers vont de '.$this->money($s['min']).' à '.$this->money($s['max']).' par mois'.($s['avg'] ? ', pour une moyenne d\'environ '.$this->money($s['avg']) : '').'.'
            : ($s['min'] ? 'Loyer à partir de '.$this->money($s['min']).' par mois.' : '');
        $entry = $s['entry_min'] ? ' Pour entrer, comptez à partir de '.$this->money($s['entry_min']).' (caution, avance et frais d\'agence compris).' : '';

        $templates = [
            fn () => ($count ? "Découvrez {$count} {$subject} à louer {$place}, tous vérifiés par l'équipe EnPix avant publication. " : "Vous cherchez des {$subject} à louer {$place} ? ")
                ."{$range}{$entry} Chaque annonce indique le loyer, le coût d'entrée, les compteurs et la disponibilité.",
            fn () => "Trouver un logement {$place} devient simple : ".($count ? "{$count} {$subject} sont disponibles en ce moment. " : "les nouvelles annonces de {$subject} apparaissent ici dès leur validation. ")
                ."{$range}{$entry} Posez vos questions et organisez une visite directement depuis l'annonce.",
            fn () => ($count ? "{$count} offres de {$subject} {$place} : " : "Location de {$subject} {$place} : ")
                ."photos, vidéos, conditions d'entrée détaillées et disponibilité à jour. {$range}{$entry} L'équipe EnPix vous accompagne jusqu'à la visite.",
            fn () => "Vous voulez louer {$place} ? Comparez les {$subject} disponibles selon votre budget, le nombre de pièces et le coût d'entrée. "
                .($count ? "Aujourd'hui, {$count} annonces correspondent. " : '')."{$range}{$entry}",
        ];

        $text = trim(preg_replace('/\s+/', ' ', $templates[crc32($this->page->path()) % count($templates)]()));

        return ($s['offers'] ?? 0) > 0 ? $text.' '.$this->offerSentence($s['offers']) : $text;
    }

    public function bottomContent(): ?string
    {
        return $this->custom()?->bottom_content;
    }

    /**
     * FAQ (3 à 5 questions) : celle de l'admin, sinon générée à partir des données réelles.
     *
     * @return list<array{q: string, a: string}>
     */
    public function faq(): array
    {
        $custom = array_values(array_filter((array) $this->custom()?->faq, fn ($item) => filled($item['q'] ?? null) && filled($item['a'] ?? null)));

        if ($custom !== []) {
            return $custom;
        }

        $s = $this->stats();
        $subject = mb_strtolower($this->page->subject());
        $place = $this->place();
        $faq = [];

        if ($s['min'] && $s['max']) {
            $faq[] = [
                'q' => "Quel est le loyer d'un logement {$place} ?",
                'a' => "Sur EnPix, les {$s['count']} annonces de {$subject} disponibles {$place} affichent des loyers de ".$this->money($s['min']).' à '.$this->money($s['max']).' par mois'
                    .($s['avg'] ? ' (moyenne d\'environ '.$this->money($s['avg']).').' : '.'),
            ];
        }

        $faq[] = [
            'q' => 'Combien faut-il pour entrer dans un logement ?',
            'a' => 'Le coût d\'entrée comprend la caution, l\'avance sur loyer et les éventuels frais d\'agence ; il dépend de chaque propriétaire. Il est calculé et affiché sur chaque annonce'
                .($s['entry_min'] ? ' et, pour cette recherche, il commence à '.$this->money($s['entry_min']).'.' : '.'),
        ];

        $faq[] = [
            'q' => 'Les annonces sont-elles vérifiées ?',
            'a' => 'Oui. Chaque annonce publiée sur EnPix est relue et validée par notre équipe avant d\'être mise en ligne. Les annonces louées sont signalées puis retirées.',
        ];

        $faq[] = [
            'q' => 'Comment organiser une visite ?',
            'a' => 'Touchez « Discuter » sur l\'annonce qui vous intéresse : l\'équipe EnPix vous répond, vérifie la disponibilité et organise la visite avec vous.',
        ];

        if ($this->page->type === PropertyType::ChambreSalon || $this->page->type === PropertyType::Studio) {
            $faq[] = [
                'q' => 'Faut-il vérifier le type de compteur ?',
                'a' => 'Oui : chaque annonce précise si les compteurs d\'électricité et d\'eau sont individuels, partagés ou prépayés. Vérifiez-le pendant la visite.',
            ];
        }

        return array_slice($faq, 0, 5);
    }

    /** Phrase d'accroche (exacte, d'après les paramètres) quand la page contient des logements EnPix. */
    private function offerSentence(int $offers): string
    {
        return ($offers > 1 ? $offers.' de ces logements sont gérés' : 'Un de ces logements est géré').' par EnPix : frais d\'agence à '
            .\App\Support\Offre::pourcentageTexte().' d\'un mois de loyer au lieu d\''.\App\Support\Offre::moisMarcheTexte().' en général, et visite dès '
            .\App\Support\Offre::fcfa(\App\Support\Offre::visitePremiere()).'.';
    }

    private function place(): string
    {
        return $this->page->place();
    }

    private function money(int $amount): string
    {
        return number_format($amount, 0, ',', ' ').' FCFA';
    }
}
