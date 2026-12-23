<?php

namespace App\Livewire\Pages;

use App\Enums\PropertyType;
use App\Livewire\Concerns\HandlesFavorites;
use App\Models\Guide;
use App\Models\Property;
use App\Services\Seo\LandingContent;
use App\Services\Seo\LandingPage;
use App\Services\Seo\SchemaBuilder;
use App\Services\Seo\SeoService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Pages de location : /location, /location/{commune}, /location/{type}, /location/{commune}/{quartier},
 * /location/{commune}/{type}, /location/{commune}/{type}-{n}-pieces.
 *
 * La commune, le quartier, le type et les pièces font partie du CHEMIN (pages indexables, voir LandingPage) ;
 * les autres filtres (budget, coût d'entrée, meublé…) sont en paramètres : la page reste canonique vers
 * l'adresse propre. Tout le contenu SEO (H1, texte, FAQ, liens) est rendu côté serveur, et la pagination
 * a de vrais liens ?page=N sous le défilement infini.
 */
#[Layout('layouts::app-mobile')]
class Search extends Component
{
    use HandlesFavorites;

    public const PAGE_SIZE = 12;

    public const SORTS = [
        'recent' => 'Plus récents',
        'price_asc' => 'Loyer croissant',
        'price_desc' => 'Loyer décroissant',
        'entry_cost' => 'Plus économiques à l\'entrée',
    ];

    /** Paramètres qui relancent la recherche depuis le début. */
    private const FILTERS = ['q', 'offer', 'minPrice', 'maxPrice', 'maxEntry', 'furnished', 'availableNow', 'individualMeter', 'parking', 'guard', 'sort'];

    /** Chemin de la page (verrouillé : changer de commune / type = changer de page). */
    #[Locked]
    public ?string $first = null;

    #[Locked]
    public ?string $second = null;

    #[Url(except: '')]
    public string $q = '';

    /** Avantages EnPix uniquement (logements gérés par l'agence). */
    #[Url(as: 'avantages', except: false)]
    public bool $offer = false;

    #[Url(as: 'loyer_min', except: '')]
    public string $minPrice = '';

    #[Url(as: 'loyer_max', except: '')]
    public string $maxPrice = '';

    #[Url(as: 'entree_max', except: '')]
    public string $maxEntry = '';

    #[Url(as: 'meuble', except: false)]
    public bool $furnished = false;

    #[Url(as: 'dispo', except: false)]
    public bool $availableNow = false;

    #[Url(as: 'compteur', except: false)]
    public bool $individualMeter = false;

    #[Url(as: 'parking', except: false)]
    public bool $parking = false;

    #[Url(as: 'gardien', except: false)]
    public bool $guard = false;

    #[Url(as: 'tri', except: 'recent')]
    public string $sort = 'recent';

    /** Page de départ (lien ?page=N, suivi par les moteurs). */
    #[Url(except: 1)]
    public int $page = 1;

    /** Pages ajoutées par le défilement infini. */
    public int $extraPages = 0;

    /** Choix de la feuille de filtres (commune, type, pièces) : changent l'adresse de la page. */
    public string $communeChoice = '';

    public string $typeChoice = '';

    public string $roomsChoice = '';

    public function mount(?string $first = null, ?string $second = null): void
    {
        $landing = LandingPage::resolve($first, $second);

        if (! $landing) {
            // Quartier inconnu (ou plus d'annonce) dans une commune connue : la commune ; sinon /location
            throw new HttpResponseException(redirect()->to(
                isset(config('location.communes')[$first]) ? (new LandingPage($first))->url() : url('/location'), 301));
        }

        $this->first = $first;
        $this->second = $second;
        $this->page = max(1, min($this->page, 500));
        // Page au-delà de la dernière (annonces louées entre-temps) : la dernière page existante
        if ($this->page > 1 && $this->page > $this->lastPage) {
            throw new HttpResponseException(redirect()->to($this->pageUrl($this->lastPage), 301));
        }

        $this->communeChoice = $landing->communeSlug ?? '';
        $this->typeChoice = $landing->type?->value ?? '';
        $this->roomsChoice = (string) ($landing->rooms ?? '');
    }

    #[Computed]
    public function landing(): LandingPage
    {
        return LandingPage::resolve($this->first, $this->second) ?? new LandingPage;
    }

    #[Computed]
    public function content(): LandingContent
    {
        return new LandingContent($this->landing);
    }

    public function updated(string $name): void
    {
        if (in_array($name, self::FILTERS, true)) {
            $this->page = 1;
            $this->extraPages = 0;
        }

        if (in_array($name, ['communeChoice', 'typeChoice', 'roomsChoice'], true)) {
            $this->goToLanding();
        }
    }

    /** Commune / type / pièces choisis : page de location correspondante (filtres en paramètres conservés). */
    private function goToLanding(): void
    {
        $commune = isset(config('location.communes')[$this->communeChoice]) ? $this->communeChoice : null;
        $type = PropertyType::tryFrom($this->typeChoice);
        $type = $type?->isRentable() ? $type : null;
        $rooms = $type?->hasRoomVariants() && in_array((int) $this->roomsChoice, [2, 3, 4, 5], true) ? (int) $this->roomsChoice : null;

        // Quartier conservé si la commune ne change pas et qu'aucun type n'est choisi
        $current = $this->landing;
        $landing = $commune && $commune === $current->communeSlug && $current->quartier && ! $type
            ? $current
            : new LandingPage($commune, $type, $rooms);

        $this->redirect($landing->url().$this->queryString(), navigate: true);
    }

    public function loadMore(): void
    {
        if ($this->hasMore) {
            $this->extraPages++;
            unset($this->hasMore, $this->properties);
        }
    }

    public function resetFilters(): void
    {
        $this->reset('q', 'offer', 'minPrice', 'maxPrice', 'maxEntry', 'furnished', 'availableNow', 'individualMeter', 'parking', 'guard');
        $this->page = 1;
        $this->extraPages = 0;
    }

    public function removeFilter(string $name): void
    {
        if (in_array($name, self::FILTERS, true) && $name !== 'sort') {
            $this->reset($name);
            $this->page = 1;
            $this->extraPages = 0;
        }

        if ($name === 'landing') {
            $this->redirect(url('/location').$this->queryString(), navigate: true);
        }
    }

    /**
     * Filtres en paramètres, nettoyés (toute valeur inattendue est ignorée).
     *
     * @return array<string, mixed>
     */
    protected function queryFilters(): array
    {
        // Montant : chiffres (et espaces / points de séparation) uniquement, sinon ignoré
        $digits = fn (string $v) => preg_match('/^[\d\s.\x{00A0}]+$/u', $v) && ($d = preg_replace('/\D/', '', $v)) !== '' ? min((int) $d, 100_000_000) : null;

        return array_filter([
            'q' => mb_substr(trim($this->q), 0, 100) ?: null,
            'offer' => $this->offer ?: null,
            'min_price' => $digits($this->minPrice),
            'max_price' => $digits($this->maxPrice),
            'max_entry_cost' => $digits($this->maxEntry),
            'furnished' => $this->furnished ?: null,
            'available_now' => $this->availableNow ?: null,
            'individual_meter' => $this->individualMeter ?: null,
            'parking' => $this->parking ?: null,
            'guard' => $this->guard ?: null,
        ], fn ($v) => $v !== null);
    }

    protected function filters(): array
    {
        return [...$this->landing->filters(), ...$this->queryFilters()];
    }

    private function queryString(): string
    {
        $query = array_filter([
            'q' => $this->q ?: null,
            'avantages' => $this->offer ? 1 : null,
            'loyer_min' => $this->minPrice ?: null,
            'loyer_max' => $this->maxPrice ?: null,
            'entree_max' => $this->maxEntry ?: null,
            'meuble' => $this->furnished ? 1 : null,
            'dispo' => $this->availableNow ? 1 : null,
            'compteur' => $this->individualMeter ? 1 : null,
            'parking' => $this->parking ? 1 : null,
            'gardien' => $this->guard ? 1 : null,
            'tri' => $this->sort !== 'recent' ? $this->sort : null,
        ]);

        return $query ? '?'.http_build_query($query) : '';
    }

    /** Lien vers une autre page de la liste, filtres conservés (vrai lien <a href>, suivi par Google). */
    public function pageUrl(int $page): string
    {
        $query = parse_url($this->queryString(), PHP_URL_QUERY);
        parse_str((string) $query, $params);

        if ($page > 1) {
            $params['page'] = $page;
        }

        return $this->landing->url().($params ? '?'.http_build_query($params) : '');
    }

    #[Computed]
    public function properties(): Collection
    {
        return Property::query()
            ->published()
            ->forCards()
            ->filter([...$this->filters(), 'sort' => array_key_exists($this->sort, self::SORTS) ? $this->sort : 'recent'])
            ->skip(($this->page - 1) * self::PAGE_SIZE)
            ->take(self::PAGE_SIZE * (1 + $this->extraPages))
            ->get();
    }

    #[Computed]
    public function total(): int
    {
        return $this->queryFilters() === []
            ? $this->content->stats()['count']
            : Property::query()->published()->filter($this->filters())->count();
    }

    #[Computed]
    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / self::PAGE_SIZE));
    }

    /** Dernière page affichée (page de départ + pages chargées au défilement). */
    public function shownUntilPage(): int
    {
        return $this->page + $this->extraPages;
    }

    #[Computed]
    public function hasMore(): bool
    {
        return $this->shownUntilPage() < $this->lastPage;
    }

    /** Filtres actifs en puces supprimables : [propriété => libellé]. */
    #[Computed]
    public function activeFilters(): array
    {
        $f = $this->queryFilters();
        $money = fn (int $v) => Property::money($v);

        return array_filter([
            'q' => isset($f['q']) ? '« '.$f['q'].' »' : null,
            'offer' => isset($f['offer']) ? 'Avantages EnPix' : null,
            'minPrice' => isset($f['min_price']) ? 'Loyer ≥ '.$money($f['min_price']) : null,
            'maxPrice' => isset($f['max_price']) ? 'Loyer ≤ '.$money($f['max_price']) : null,
            'maxEntry' => isset($f['max_entry_cost']) ? 'Entrée ≤ '.$money($f['max_entry_cost']) : null,
            'furnished' => isset($f['furnished']) ? 'Meublé' : null,
            'availableNow' => isset($f['available_now']) ? 'Disponible maintenant' : null,
            'individualMeter' => isset($f['individual_meter']) ? 'Compteur individuel' : null,
            'parking' => isset($f['parking']) ? 'Parking' : null,
            'guard' => isset($f['guard']) ? 'Gardien' : null,
        ]);
    }

    /** Fourchette du curseur de budget (loyers mensuels réels du site, arrondis). */
    #[Computed]
    public function budgetRange(): array
    {
        return Cache::remember('location:budget-range', 3600, function () {
            $base = Property::query()->published()->where('lease_duration', 'longue_duree')->where('price', '>', 0);
            $max = (int) (clone $base)->max('price');

            return ['min' => 0, 'max' => max(100_000, (int) ceil($max / 50_000) * 50_000), 'step' => 5_000];
        });
    }

    /**
     * Maillage interne : quartiers de la commune, communes voisines, types proches, guides.
     *
     * @return array<string, list<array{label: string, url: string}>>
     */
    #[Computed]
    public function links(): array
    {
        $landing = $this->landing;
        $communes = config('location.communes');
        $links = ['quartiers' => [], 'communes' => [], 'types' => []];

        if ($landing->communeSlug) {
            foreach (LandingPage::quartiersOf($landing->communeSlug) as $slug => $name) {
                if ($slug !== $landing->quartierSlug) {
                    $links['quartiers'][] = ['label' => $name, 'url' => (new LandingPage($landing->communeSlug, null, null, $name, $slug))->url()];
                }
            }

            foreach (config('location.neighbors')[$landing->communeSlug] ?? [] as $slug) {
                if (isset($communes[$slug])) {
                    $page = new LandingPage($slug, $landing->type, $landing->rooms);
                    $links['communes'][] = ['label' => $page->subject().' à '.$communes[$slug], 'url' => $page->url()];
                }
            }
        } else {
            foreach ($communes as $slug => $name) {
                $page = new LandingPage($slug, $landing->type, $landing->rooms);
                $links['communes'][] = ['label' => ($landing->type ? $page->subject().' à ' : 'Location à ').$name, 'url' => $page->url()];
            }
        }

        // Types proches dans la même commune (ou partout) ; pièces voisines pour un appartement…
        $base = $landing->communeSlug;
        if ($landing->type?->hasRoomVariants()) {
            foreach ([2, 3, 4, 5] as $rooms) {
                if ($rooms !== $landing->rooms) {
                    $page = new LandingPage($base, $landing->type, $rooms);
                    $links['types'][] = ['label' => $page->subject().' '.$page->place(), 'url' => $page->url()];
                }
            }
        }

        foreach (PropertyType::rentable() as $type) {
            if ($type !== $landing->type) {
                $page = new LandingPage($base, $type);
                $links['types'][] = ['label' => $page->subject().' '.$page->place(), 'url' => $page->url()];
            }
        }

        $links['quartiers'] = array_slice($links['quartiers'], 0, 24);
        $links['types'] = array_slice($links['types'], 0, 12);

        return $links;
    }

    #[Computed]
    public function guides(): Collection
    {
        return Guide::forLocation($this->landing->communeName(), [$this->landing->path()], 3);
    }

    public function render(SeoService $seo, SchemaBuilder $schema)
    {
        $data = $seo->landing($this->landing, $this->content, $this->page, $this->queryFilters() !== [] || $this->sort !== 'recent');

        if ($this->page > 1) {
            $data->prev = $this->pageUrl($this->page - 1);
        }
        if ($this->page < $this->lastPage) {
            $data->next = $this->pageUrl($this->page + 1);
        }

        $data->addSchema($schema->itemList($this->properties->take(self::PAGE_SIZE), $this->content->h1()));

        return view('livewire.pages.search')->layoutData(['seoData' => $data, 'title' => $this->content->h1()]);
    }
}
