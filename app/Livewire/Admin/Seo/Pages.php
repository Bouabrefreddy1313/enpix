<?php

namespace App\Livewire\Admin\Seo;

use App\Models\SeoPage;
use App\Services\Seo\LandingContent;
use App\Services\Seo\LandingPage;
use App\Support\HomeCache;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * /admin/seo/pages — pages de location (commune, quartier, type, pièces) : indexée ou non,
 * nombre d'annonces, vues sur 30 jours, texte rédigé ou non.
 */
#[Layout('layouts::admin')]
#[Title('SEO · Pages de location')]
class Pages extends Component
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'filtre', except: 'utiles')]
    public string $filter = 'utiles';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    #[Computed]
    public function pages(): Collection
    {
        $views = HomeCache::landingViews();
        $custom = SeoPage::query()->get()->keyBy('path');

        return collect(LandingPage::all())
            ->map(function (LandingPage $page) use ($views, $custom) {
                $content = new LandingContent($page);
                $path = $page->path();

                return (object) [
                    'path' => $path,
                    'h1' => $content->h1(),
                    'count' => $content->stats()['count'],
                    'views' => $views[$path] ?? 0,
                    'indexable' => $content->indexable(),
                    'written' => (bool) $custom->get($path)?->hasWrittenContent(),
                    'forced' => $custom->get($path)?->index,
                ];
            })
            ->filter(fn ($row) => match ($this->filter) {
                'indexees' => $row->indexable,
                'noindex' => ! $row->indexable,
                'a-rediger' => $row->count > 0 && ! $row->written,
                'toutes' => true,
                default => $row->count > 0 || $row->written || $row->views > 0,
            })
            ->when($this->search !== '', fn ($c) => $c->filter(fn ($row) => str_contains($row->path, \Illuminate\Support\Str::slug($this->search)) || str_contains(mb_strtolower($row->h1), mb_strtolower($this->search))))
            ->sortByDesc(fn ($row) => [$row->views, $row->count])
            ->values();
    }

    public function render()
    {
        return view('livewire.admin.seo.pages');
    }
}
