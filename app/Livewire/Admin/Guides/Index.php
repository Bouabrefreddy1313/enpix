<?php

namespace App\Livewire\Admin\Guides;

use App\Models\Guide;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** /admin/guides — articles (brouillons et publiés). */
#[Layout('layouts::admin')]
#[Title('Guides')]
class Index extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    #[Computed]
    public function guides()
    {
        return Guide::query()->with('author:id,name')->latest('updated_at')
            ->get(['id', 'title', 'slug', 'category', 'status', 'published_at', 'updated_at', 'views_count', 'author_id']);
    }

    public function delete(int $id): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $guide = Guide::query()->findOrFail($id);

        // Guide déjà publié : son adresse redirige vers la liste des guides (jamais de 404)
        if ($guide->published_at) {
            \App\Models\Redirect::remember('/guide/'.$guide->slug, '/guides');
        }

        $guide->delete();
        unset($this->guides);
        $this->dispatch('toast', message: 'Guide supprimé.', type: 'success');
    }

    public function render()
    {
        return view('livewire.admin.guides.index');
    }
}
