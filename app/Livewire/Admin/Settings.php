<?php

namespace App\Livewire\Admin;

use App\Services\Seo\SitemapGenerator;
use App\Support\Settings as SiteSettings;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * /admin/parametres — réglages SEO globaux, réseaux sociaux et coordonnées de l'agence
 * (identiques partout : pied de page, page Contact, données structurées).
 */
#[Layout('layouts::admin')]
#[Title('Paramètres')]
class Settings extends Component
{
    /** @var array<string, mixed> clés "seo.site_name" écrites "seo__site_name" (Livewire n'accepte pas les points) */
    public array $values = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        foreach (array_keys(SiteSettings::defaults()) as $key) {
            $this->values[self::field($key)] = SiteSettings::get($key);
        }

        // Horaires : 7 lignes (ouvert / fermé, heures)
        $this->values['agency__horaires'] = collect(\App\Support\OpeningHours::schedule())
            ->mapWithKeys(fn ($slot, $day) => [$day => ['open' => $slot !== null, 'from' => $slot[0] ?? '08:00', 'to' => $slot[1] ?? '18:00']])->all();
    }

    public static function field(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    protected function rules(): array
    {
        $url = ['nullable', 'url:https', 'max:255'];

        return [
            'values.seo__site_name' => ['required', 'string', 'max:40'],
            'values.seo__default_title' => ['required', 'string', 'max:60'],
            'values.seo__default_description' => ['required', 'string', 'max:160'],
            'values.seo__og_image' => ['nullable', 'string', 'max:255', 'regex:#^(/|https://)#'],
            'values.seo__google_verification' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'values.seo__bing_verification' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'values.social__facebook' => $url,
            'values.social__instagram' => $url,
            'values.social__tiktok' => $url,
            'values.agency__name' => ['required', 'string', 'max:80'],
            'values.agency__phone' => ['nullable', 'string', 'max:30'],
            'values.agency__whatsapp' => ['nullable', 'string', 'max:30'],
            'values.agency__email' => ['nullable', 'email', 'max:120'],
            'values.agency__street' => ['nullable', 'string', 'max:150'],
            'values.agency__district' => ['nullable', 'string', 'max:100'],
            'values.agency__city' => ['required', 'string', 'max:80'],
            'values.agency__country' => ['required', 'string', 'size:2'],
            'values.agency__latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'values.agency__longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'values.agency__hours' => ['nullable', 'string', 'max:200'],
            // Offre EnPix
            'values.offre__frais_agence_pourcentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'values.offre__frais_agence_marche_mois' => ['required', 'numeric', 'min:0.5', 'max:3'],
            'values.offre__visite_prix_premiere' => ['required', 'integer', 'min:0', 'max:100000'],
            'values.offre__visite_prix_suivante' => ['required', 'integer', 'min:0', 'max:100000'],
            'values.offre__visite_prix_marche' => ['required', 'integer', 'min:0', 'max:100000'],
            'values.offre__caution_mois_defaut' => ['required', 'integer', 'min:0', 'max:12'],
            'values.offre__avance_mois_defaut' => ['required', 'integer', 'min:0', 'max:12'],
            'values.offre__afficher_compteur' => ['boolean'],
            'values.offre__barre_annonce' => ['boolean'],
            'values.agency__horaires' => ['array'],
            'values.agency__horaires.*.open' => ['boolean'],
            'values.agency__horaires.*.from' => ['required_if_accepted:values.agency__horaires.*.open', 'nullable', 'date_format:H:i'],
            'values.agency__horaires.*.to' => ['required_if_accepted:values.agency__horaires.*.open', 'nullable', 'date_format:H:i'],
        ];
    }

    protected function validationAttributes(): array
    {
        return collect(array_keys(SiteSettings::defaults()))
            ->mapWithKeys(fn ($key) => ['values.'.self::field($key) => str_replace(['seo.', 'social.', 'agency.', '_'], ['', '', '', ' '], $key)])
            ->all();
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->validate();

        $before = \App\Support\Offre::pourJs();

        // Horaires normalisés : [jour => [ouverture, fermeture] | null] ; aucun jour ouvert = pas d'horaires
        $hours = collect($this->values['agency__horaires'] ?? [])
            ->map(fn ($d) => ! empty($d['open']) && ($d['from'] ?? '') < ($d['to'] ?? '') ? [$d['from'], $d['to']] : null)->all();
        $this->values['agency__horaires'] = collect($hours)->filter()->isEmpty() ? null : $hours;

        $data = [];
        foreach (array_keys(SiteSettings::defaults()) as $key) {
            $value = $this->values[self::field($key)] ?? null;
            $data[$key] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
            if (str_starts_with($key, 'offre.') && $value !== null) {
                $data[$key] = is_bool($value) ? $value : (float) $value + 0; // nombres (30, 1, 2000…)
            }
        }

        SiteSettings::put($data);

        // Montants de l'offre modifiés : coût d'entrée et économie des logements EnPix recalculés (sauf loués)
        if ($before !== \App\Support\Offre::pourJs()) {
            \App\Models\Property::query()->where('offre_frais_reduits', true)->where('status', '!=', 'loue')
                ->each(fn (\App\Models\Property $p) => $p->save());
        }

        $this->mount(); // horaires réaffichés sous forme de lignes
        \App\Support\HomeCache::flush();
        \App\Services\Seo\LandingContent::flush();
        SitemapGenerator::forget();

        $this->dispatch('toast', message: 'Paramètres enregistrés.', type: 'success');
    }

    public function render()
    {
        return view('livewire.admin.settings');
    }
}
