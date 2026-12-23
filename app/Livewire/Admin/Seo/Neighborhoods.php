<?php

namespace App\Livewire\Admin\Seo;

use App\Models\Neighborhood;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** /admin/seo/quartiers — fiches quartiers (description, ambiance, points forts), réutilisées sur les annonces et les pages de quartier. */
#[Layout('layouts::admin')]
#[Title('SEO · Fiches quartiers')]
class Neighborhoods extends Component
{
    #[Url(as: 'commune', except: '')]
    public string $filter = '';

    public ?int $editingId = null;

    public string $commune = '';

    public string $name = '';

    public string $ambiance = '';

    public string $description = '';

    /** Un point fort par ligne. */
    public string $highlights = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    #[Computed]
    public function neighborhoods()
    {
        return Neighborhood::query()->when($this->filter !== '', fn ($q) => $q->where('commune', $this->filter))
            ->orderBy('commune')->orderBy('name')->get();
    }

    /** Quartiers présents dans les annonces mais sans fiche (à rédiger en priorité). */
    #[Computed]
    public function missing(): array
    {
        $existing = Neighborhood::query()->get(['commune', 'slug'])->map(fn ($n) => $n->commune.'|'.$n->slug)->all();

        return \App\Models\Property::query()->published()->whereNotNull('quartier')
            ->selectRaw('commune, quartier, count(*) as total')->groupBy('commune', 'quartier')->orderByDesc('total')->limit(40)
            ->toBase()->get()
            ->reject(fn ($r) => in_array($r->commune.'|'.Str::slug($r->quartier), $existing, true))
            ->take(12)->values()->all();
    }

    public function create(string $commune = '', string $name = ''): void
    {
        $this->reset('editingId', 'ambiance', 'description', 'highlights');
        $this->commune = $commune;
        $this->name = $name;
        $this->editingId = 0;
    }

    public function edit(int $id): void
    {
        $n = Neighborhood::query()->findOrFail($id);
        $this->fill([
            'editingId' => $n->id, 'commune' => $n->commune, 'name' => $n->name,
            'ambiance' => (string) $n->ambiance, 'description' => (string) $n->description,
            'highlights' => implode("\n", (array) $n->highlights),
        ]);
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->validate([
            'commune' => ['required', Rule::in(config('immo.communes'))],
            'name' => ['required', 'string', 'max:120', function ($attr, $value, $fail) {
                $exists = Neighborhood::query()->where('commune', $this->commune)->where('slug', Str::slug($value))
                    ->when($this->editingId, fn ($q) => $q->whereKeyNot($this->editingId))->exists();
                if ($exists) {
                    $fail('Ce quartier a déjà une fiche dans cette commune.');
                }
            }],
            'ambiance' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'highlights' => ['nullable', 'string', 'max:1000'],
        ], [], ['name' => 'quartier']);

        $data = [
            'commune' => $this->commune,
            'name' => trim($this->name),
            'slug' => Str::slug($this->name),
            'ambiance' => trim($this->ambiance) ?: null,
            'description' => trim($this->description) ?: null,
            'highlights' => collect(preg_split('/\R/', $this->highlights))->map(fn ($l) => trim($l))->filter()->take(8)->values()->all() ?: null,
        ];

        $this->editingId
            ? Neighborhood::query()->findOrFail($this->editingId)->update($data)
            : Neighborhood::query()->create($data);

        \App\Services\Seo\SitemapGenerator::forget();
        $this->reset('editingId');
        unset($this->neighborhoods, $this->missing);
        $this->dispatch('toast', message: 'Fiche quartier enregistrée.', type: 'success');
    }

    public function delete(int $id): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        Neighborhood::query()->findOrFail($id)->delete();
        unset($this->neighborhoods, $this->missing);
    }

    public function render()
    {
        return view('livewire.admin.seo.neighborhoods');
    }
}
