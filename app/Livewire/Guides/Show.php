<?php

namespace App\Livewire\Guides;

use App\Models\Guide;
use App\Services\Seo\LandingPage;
use App\Services\Seo\SeoService;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** /guide/{slug} — article (rendu serveur : sommaire, temps de lecture, articles liés, liens vers les pages de location). */
#[Layout('layouts::app-mobile')]
class Show extends Component
{
    public Guide $guide;

    public function mount(Guide $guide): void
    {
        // Brouillon : visible uniquement par l'admin (aperçu, noindex)
        abort_unless($guide->isPublished() || auth()->user()?->isAdmin(), 404);

        $this->guide = $guide;

        if ($guide->isPublished()) {
            Guide::withoutTimestamps(fn () => $guide->newQuery()->whereKey($guide->id)->increment('views_count'));
        }
    }

    /** @return list<array{label: string, url: string}> */
    public function landingLinks(): array
    {
        return collect((array) $this->guide->related_paths)
            ->map(function (string $path) {
                $segments = explode('/', trim($path, '/'));
                $page = ($segments[0] ?? null) === 'location' ? LandingPage::resolve($segments[1] ?? null, $segments[2] ?? null) : null;

                return $page ? ['label' => $page->subject().' à louer '.$page->place(), 'url' => $page->url()] : null;
            })
            ->filter()->values()->all();
    }

    public function render(SeoService $seo)
    {
        return view('livewire.guides.show', [
            'related' => $this->guide->related(),
            'seo' => $data = $seo->guide($this->guide),
        ])->layoutData(['seoData' => $data]);
    }
}
