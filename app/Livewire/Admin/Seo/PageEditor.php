<?php

namespace App\Livewire\Admin\Seo;

use App\Models\SeoPage;
use App\Services\Seo\LandingContent;
use App\Services\Seo\LandingPage;
use App\Services\Seo\SeoService;
use App\Services\Seo\SitemapGenerator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * /admin/seo/pages/modifier?path=/location/cocody — titre, description, H1, introduction,
 * texte de bas de page (Markdown), FAQ et indexation d'une page de location. Aperçu Google en direct.
 */
#[Layout('layouts::admin')]
#[Title('SEO · Rédiger une page')]
class PageEditor extends Component
{
    #[Locked]
    public string $path = '';

    public string $title = '';

    public string $meta_description = '';

    public string $h1 = '';

    public string $intro = '';

    public string $bottom_content = '';

    /** @var list<array{q: string, a: string}> */
    public array $faq = [];

    /** 'auto' | '1' | '0' */
    public string $index = 'auto';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $path = '/'.trim((string) request()->query('path'), '/');
        $segments = explode('/', trim($path, '/'));
        abort_unless(($segments[0] ?? null) === 'location' && count($segments) <= 3, 404);
        abort_unless(LandingPage::resolve($segments[1] ?? null, $segments[2] ?? null) !== null, 404);

        $this->path = $path;

        if ($page = SeoPage::forPath($path)) {
            $this->fill([
                'title' => (string) $page->title,
                'meta_description' => (string) $page->meta_description,
                'h1' => (string) $page->h1,
                'intro' => (string) $page->intro,
                'bottom_content' => (string) $page->bottom_content,
                'faq' => array_values((array) $page->faq),
                'index' => $page->index === null ? 'auto' : ($page->index ? '1' : '0'),
            ]);
        }
    }

    #[Computed]
    public function landing(): LandingPage
    {
        $segments = explode('/', trim($this->path, '/'));

        return LandingPage::resolve($segments[1] ?? null, $segments[2] ?? null);
    }

    public function addQuestion(): void
    {
        if (count($this->faq) < 8) {
            $this->faq[] = ['q' => '', 'a' => ''];
        }
    }

    public function removeQuestion(int $i): void
    {
        unset($this->faq[$i]);
        $this->faq = array_values($this->faq);
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->validate([
            'title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:170'],
            'h1' => ['nullable', 'string', 'max:120'],
            'intro' => ['nullable', 'string', 'max:2000'],
            'bottom_content' => ['nullable', 'string', 'max:30000'],
            'faq' => ['array', 'max:8'],
            'faq.*.q' => ['nullable', 'string', 'max:200'],
            'faq.*.a' => ['nullable', 'string', 'max:1500'],
            'index' => ['required', 'in:auto,0,1'],
        ]);

        $faq = array_values(array_filter(array_map(fn ($i) => ['q' => trim($i['q'] ?? ''), 'a' => trim($i['a'] ?? '')], $this->faq), fn ($i) => $i['q'] !== '' && $i['a'] !== ''));

        SeoPage::query()->updateOrCreate(['path' => $this->path], [
            'title' => trim($this->title) ?: null,
            'meta_description' => trim($this->meta_description) ?: null,
            'h1' => trim($this->h1) ?: null,
            'intro' => trim($this->intro) ?: null,
            'bottom_content' => trim($this->bottom_content) ?: null,
            'faq' => $faq ?: null,
            'index' => $this->index === 'auto' ? null : $this->index === '1',
        ]);

        SitemapGenerator::forget();
        $this->dispatch('toast', message: 'Page enregistrée.', type: 'success');
    }

    public function render(SeoService $seo)
    {
        $content = new LandingContent($this->landing);

        return view('livewire.admin.seo.page-editor', [
            'auto' => [
                'title' => $this->landing->h1(),
                'h1' => $this->landing->h1(),
                'stats' => $content->stats(),
            ],
            'preview' => [
                'title' => SeoService::brand(trim($this->title) ?: $content->title()),
                'description' => trim($this->meta_description) ?: $content->metaDescription(),
                'url' => preg_replace('#^https?://#', '', $this->landing->url()),
            ],
        ]);
    }
}
