<?php

namespace App\Livewire\Guides;

use App\Enums\GuideCategory;
use App\Models\Guide;
use App\Services\Seo\SeoService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** /guides — articles publiés (quartiers, conseils locataires, démarches). */
#[Layout('layouts::app-mobile')]
class Index extends Component
{
    #[Url(as: 'categorie', except: '')]
    public string $category = '';

    #[Computed]
    public function guides(): Collection
    {
        return Guide::query()->published()
            ->when(GuideCategory::tryFrom($this->category), fn ($q, $c) => $q->where('category', $c->value))
            ->with('media')
            ->latest('published_at')
            ->get(['id', 'title', 'slug', 'category', 'excerpt', 'body', 'published_at', 'updated_at']);
    }

    public function render(SeoService $seo)
    {
        $data = $seo->page('Guides pour louer à Abidjan', 'Quartiers, conseils aux locataires, démarches : nos guides pour bien choisir et louer votre logement à Abidjan.', '/guides');

        if ($this->category !== '') {
            $data->canonical = SeoService::canonical('/guides');
        }

        return view('livewire.guides.index')->layoutData(['seoData' => $data]);
    }
}
