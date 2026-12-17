<?php

namespace App\Livewire\Pages;

use App\Enums\PropertyFeature;
use App\Enums\PropertyType;
use App\Enums\TransactionType;
use App\Livewire\Concerns\HandlesFavorites;
use App\Models\Property;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * /annonces — recherche avec filtres synchronisés dans l'URL et défilement infini.
 */
#[Layout('layouts::app-mobile')]
#[Title('Annonces')]
class Search extends Component
{
    use HandlesFavorites;

    public const PAGE_SIZE = 12;

    public const SORTS = [
        'recent' => 'Plus récents',
        'price_asc' => 'Prix croissant',
        'price_desc' => 'Prix décroissant',
    ];

    /** Propriétés qui, une fois modifiées, relancent la recherche depuis le début. */
    private const FILTERS = ['q', 'transaction', 'type', 'commune', 'minPrice', 'maxPrice', 'bedrooms', 'furnished', 'features', 'sort'];

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $transaction = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $commune = '';

    #[Url(as: 'prix_min', except: '')]
    public string $minPrice = '';

    #[Url(as: 'prix_max', except: '')]
    public string $maxPrice = '';

    #[Url(as: 'chambres', except: '')]
    public string $bedrooms = '';

    #[Url(as: 'meuble', except: false)]
    public bool $furnished = false;

    /** @var list<string> */
    #[Url(as: 'equipements', except: [])]
    public array $features = [];

    #[Url(as: 'tri', except: 'recent')]
    public string $sort = 'recent';

    public int $perPage = self::PAGE_SIZE;

    public function updated(string $name): void
    {
        if (in_array(str($name)->before('.')->toString(), self::FILTERS, true)) {
            $this->perPage = self::PAGE_SIZE;
        }
    }

    /** Défilement infini : appelé quand le bas de la liste devient visible. */
    public function loadMore(): void
    {
        if ($this->hasMore) {
            $this->perPage += self::PAGE_SIZE;
            unset($this->hasMore, $this->properties); // recalcul avec le nouveau perPage
        }
    }

    public function resetFilters(): void
    {
        $this->reset('q', 'transaction', 'type', 'commune', 'minPrice', 'maxPrice', 'bedrooms', 'furnished', 'features');
        $this->perPage = self::PAGE_SIZE;
    }

    public function removeFilter(string $name): void
    {
        if (in_array($name, self::FILTERS, true) && $name !== 'sort') {
            $this->reset($name);
            $this->perPage = self::PAGE_SIZE;
        }
    }

    /**
     * Filtres nettoyés : toute valeur inattendue venant de l'URL est ignorée.
     *
     * @return array<string, mixed>
     */
    protected function filters(): array
    {
        $digits = fn (string $v) => ($d = preg_replace('/\D/', '', $v)) !== '' ? (int) $d : null;

        return array_filter([
            'q' => mb_substr(trim($this->q), 0, 100) ?: null,
            'transaction' => TransactionType::tryFrom($this->transaction)?->value,
            'type' => PropertyType::tryFrom($this->type)?->value,
            'commune' => in_array($this->commune, config('immo.communes'), true) ? $this->commune : null,
            'min_price' => $digits($this->minPrice),
            'max_price' => $digits($this->maxPrice),
            'bedrooms' => in_array((int) $this->bedrooms, [1, 2, 3, 4], true) ? (int) $this->bedrooms : null,
            'furnished' => $this->furnished ?: null,
            'features' => array_values(array_intersect($this->features, PropertyFeature::values())) ?: null,
        ], fn ($v) => $v !== null);
    }

    #[Computed]
    public function properties(): Collection
    {
        return Property::query()
            ->published()
            ->forCards()
            ->filter([...$this->filters(), 'sort' => array_key_exists($this->sort, self::SORTS) ? $this->sort : 'recent'])
            ->take($this->perPage)
            ->get();
    }

    #[Computed]
    public function total(): int
    {
        return Property::query()->published()->filter($this->filters())->count();
    }

    #[Computed]
    public function hasMore(): bool
    {
        return $this->perPage < $this->total;
    }

    /** Filtres actifs affichés en puces supprimables : [propriété => libellé]. */
    #[Computed]
    public function activeFilters(): array
    {
        $f = $this->filters();
        $money = fn (int $v) => number_format($v, 0, ',', ' ').' FCFA';

        return array_filter([
            'q' => isset($f['q']) ? '« '.$f['q'].' »' : null,
            'transaction' => isset($f['transaction']) ? TransactionType::from($f['transaction'])->label() : null,
            'type' => isset($f['type']) ? PropertyType::from($f['type'])->label() : null,
            'commune' => $f['commune'] ?? null,
            'minPrice' => isset($f['min_price']) ? 'Min '.$money($f['min_price']) : null,
            'maxPrice' => isset($f['max_price']) ? 'Max '.$money($f['max_price']) : null,
            'bedrooms' => isset($f['bedrooms']) ? $f['bedrooms'].($f['bedrooms'] >= 4 ? '+' : '').' ch.' : null,
            'furnished' => isset($f['furnished']) ? 'Meublé' : null,
            'features' => isset($f['features']) ? count($f['features']).' équipement(s)' : null,
        ]);
    }

    public function render()
    {
        return view('livewire.pages.search');
    }
}
