<?php

namespace App\Livewire\Pages;

use App\Enums\ElectricityMeter;
use App\Enums\PropertyStatus;
use App\Enums\SecurityFeature;
use App\Models\Property;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * /favoris/comparer?ids=1,2,3 — 2 ou 3 logements favoris côte à côte, meilleure valeur surlignée en vert.
 */
#[Layout('layouts::app-mobile')]
#[Title('Comparer des logements')]
class Compare extends Component
{
    #[Url]
    public string $ids = '';

    public function properties(): Collection
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $this->ids))))), 0, 3);

        // Uniquement parmi les favoris de l'utilisateur, et en ligne
        return auth()->user()->favorites()->published()->forCards()->whereKey($ids)->get()
            ->sortBy(fn (Property $p) => array_search($p->id, $ids, true))->values();
    }

    /**
     * Lignes du tableau : [libellé, valeurs affichées, valeurs comparables, meilleur = min | max | true].
     *
     * @return list<array{label: string, values: list<string>, best: list<bool>}>
     */
    public function rows(Collection $p): array
    {
        $money = fn ($v) => $v ? \App\Support\Offre::fcfa($v, true) : '—';
        $yes = fn ($v) => $v === null ? '—' : ($v ? 'Oui' : 'Non');
        $individualMeter = fn (Property $x) => in_array($x->electricity_meter, [ElectricityMeter::Individuel, ElectricityMeter::Prepaye], true);

        $defs = [
            ['Loyer', fn ($x) => $x->formatted_price, fn ($x) => $x->isShortStay() ? null : $x->price, 'min'],
            ['Coût d\'entrée', fn ($x) => $money($x->entry_cost), fn ($x) => $x->entry_cost, 'min'],
            ['Pièces', fn ($x) => $x->rooms ?: '—', fn ($x) => $x->rooms, 'max'],
            ['Surface', fn ($x) => $x->surface_m2 ? $x->surface_m2.' m²' : '—', fn ($x) => $x->surface_m2, 'max'],
            ['Meublé', fn ($x) => $yes($x->furnished), fn ($x) => (bool) $x->furnished, 'true'],
            ['Compteur d\'électricité', fn ($x) => $x->electricity_meter?->label() ?? '—', $individualMeter, 'true'],
            ['Compteur d\'eau', fn ($x) => $x->water_meter?->label() ?? '—', fn ($x) => $x->water_meter?->value === 'individuel', 'true'],
            ['Sécurité', fn ($x) => collect($x->security ?? [])->map(fn ($s) => SecurityFeature::tryFrom($s)?->label())->filter()->implode(', ') ?: '—', fn ($x) => count($x->security ?? []), 'max'],
            ['Parking', fn ($x) => $yes($x->parking), fn ($x) => (bool) $x->parking, 'true'],
            ['Annonce vérifiée', fn ($x) => $x->status === PropertyStatus::Publie ? 'Oui' : '—', fn ($x) => $x->status === PropertyStatus::Publie, 'true'],
            ['Avantage EnPix', fn ($x) => $x->hasEnpixOffer() ? ($x->offre_economie ? 'Économie '.$money($x->offre_economie) : 'Visite à prix réduit') : '—', fn ($x) => $x->hasEnpixOffer(), 'true'],
        ];

        return array_map(function ($def) use ($p) {
            [$label, $show, $value, $rule] = $def;
            $values = $p->map($value)->all();
            $numbers = array_filter($values, fn ($v) => is_int($v) || is_float($v) ? $v > 0 : false);

            $best = array_map(function ($v) use ($rule, $numbers, $values) {
                return match ($rule) {
                    'min' => $numbers && $v !== null && $v > 0 && $v == min($numbers) && count(array_unique($numbers)) > 1,
                    'max' => $numbers && $v !== null && $v > 0 && $v == max($numbers) && count(array_unique($numbers)) > 1,
                    default => $v === true && in_array(false, $values, true),
                };
            }, $values);

            return ['label' => $label, 'values' => $p->map(fn ($x) => (string) $show($x))->all(), 'best' => $best];
        }, $defs);
    }

    public function render()
    {
        $properties = $this->properties();

        return view('livewire.pages.compare', ['properties' => $properties, 'rows' => $properties->count() >= 2 ? $this->rows($properties) : []]);
    }
}
