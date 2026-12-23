<?php

namespace App\Livewire\Admin\Guides;

use App\Enums\GuideCategory;
use App\Models\Guide;
use App\Services\Seo\LandingPage;
use App\Services\Seo\SitemapGenerator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Création / modification d'un guide : éditeur Markdown avec barre d'outils et aperçu, image de couverture,
 * catégorie, pages de location liées, FAQ, titre et description SEO, publication.
 */
#[Layout('layouts::admin')]
#[Title('Guide')]
class Editor extends Component
{
    use WithFileUploads;

    public ?Guide $guide = null;

    public string $title = '';

    public string $slug = '';

    public string $category = 'conseils';

    public string $excerpt = '';

    public string $body = '';

    public string $status = 'brouillon';

    public string $seo_title = '';

    public string $seo_description = '';

    /** Une adresse /location/... par ligne. */
    public string $related_paths = '';

    /** @var list<array{q: string, a: string}> */
    public array $faq = [];

    public $cover = null;

    public bool $preview = false;

    public function mount(?Guide $guide = null): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        if ($guide?->exists) {
            $this->guide = $guide;
            $this->fill([
                'title' => $guide->title,
                'slug' => $guide->slug,
                'category' => $guide->category?->value ?? 'conseils',
                'excerpt' => (string) $guide->excerpt,
                'body' => (string) $guide->body,
                'status' => $guide->status,
                'seo_title' => (string) $guide->seo_title,
                'seo_description' => (string) $guide->seo_description,
                'related_paths' => implode("\n", (array) $guide->related_paths),
                'faq' => array_values((array) $guide->faq),
            ]);
        }
    }

    public function addQuestion(): void
    {
        $this->faq[] = ['q' => '', 'a' => ''];
    }

    public function removeQuestion(int $i): void
    {
        unset($this->faq[$i]);
        $this->faq = array_values($this->faq);
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->slug = Str::slug($this->slug ?: $this->title);

        $this->validate([
            'title' => ['required', 'string', 'min:10', 'max:160'],
            'slug' => ['required', 'string', 'max:191', Rule::unique('guides', 'slug')->ignore($this->guide?->id)],
            'category' => ['required', Rule::enum(GuideCategory::class)],
            'excerpt' => ['nullable', 'string', 'max:300'],
            'body' => ['nullable', 'string', 'max:100000'],
            'status' => ['required', 'in:brouillon,publie'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:170'],
            'related_paths' => ['nullable', 'string', 'max:3000'],
            'faq.*.q' => ['nullable', 'string', 'max:200'],
            'faq.*.a' => ['nullable', 'string', 'max:1500'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        // Pages de location liées : uniquement des adresses valides
        $paths = collect(preg_split('/\R/', $this->related_paths))
            ->map(fn ($p) => '/'.trim(Str::lower(trim((string) $p)), '/'))
            ->filter(function ($p) {
                $s = explode('/', trim($p, '/'));

                return ($s[0] ?? null) === 'location' && LandingPage::resolve($s[1] ?? null, $s[2] ?? null) !== null;
            })
            ->unique()->values()->all();

        $guide = $this->guide ?? new Guide(['author_id' => auth()->id()]);
        $guide->fill([
            'title' => trim($this->title),
            'slug' => $this->slug,
            'category' => $this->category,
            'excerpt' => trim($this->excerpt) ?: null,
            'body' => $this->body,
            'status' => $this->status,
            'seo_title' => trim($this->seo_title) ?: null,
            'seo_description' => trim($this->seo_description) ?: null,
            'related_paths' => $paths ?: null,
            'faq' => array_values(array_filter($this->faq, fn ($i) => filled($i['q'] ?? null) && filled($i['a'] ?? null))) ?: null,
        ]);
        if ($this->status === 'brouillon') {
            $guide->published_at = null;
        }
        $guide->save();

        if ($this->cover) {
            $guide->addMedia($this->cover->getRealPath())
                ->usingFileName(Str::limit($guide->slug, 80, '').'.'.$this->cover->getClientOriginalExtension())
                ->toMediaCollection('cover');
            $this->cover = null;
        }

        SitemapGenerator::forget();
        $this->related_paths = implode("\n", $paths);

        session()->flash('toast', ['message' => $this->status === 'publie' ? 'Guide publié.' : 'Brouillon enregistré.', 'type' => 'success']);
        $this->redirectRoute('admin.guides.edit', $guide, navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.guides.editor', [
            'rendered' => $this->preview ? (new Guide(['body' => $this->body]))->renderedBody() : null,
            'words' => str_word_count(Str::ascii(strip_tags($this->body))),
        ])->title($this->guide ? 'Modifier le guide' : 'Nouveau guide');
    }
}
