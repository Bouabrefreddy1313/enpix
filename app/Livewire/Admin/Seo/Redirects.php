<?php

namespace App\Livewire\Admin\Seo;

use App\Models\Redirect;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * /admin/seo/redirections — redirections 301 (manuelles et automatiques : slug modifié, ancienne URL),
 * ou 410 pour une page définitivement supprimée. Les chaînes sont évitées à l'enregistrement.
 */
#[Layout('layouts::admin')]
#[Title('SEO · Redirections')]
class Redirects extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public string $from = '';

    public string $to = '';

    public int $code = 301;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function redirects()
    {
        return Redirect::query()
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('from_path', 'like', '%'.$this->search.'%')->orWhere('to_path', 'like', '%'.$this->search.'%')))
            ->latest('id')
            ->paginate(30);
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->from = Redirect::normalize($this->from);

        $this->validate([
            'from' => ['required', 'string', 'max:191', 'regex:#^/[a-z0-9\-/_.]*$#', Rule::notIn(['/', '/location', '/admin'])],
            'code' => ['required', Rule::in([301, 410])],
            'to' => [Rule::requiredIf($this->code === 301), 'nullable', 'string', 'max:500', 'regex:#^(/|https://)#', 'different:from'],
        ], [], ['from' => 'ancienne adresse', 'to' => 'nouvelle adresse']);

        if ($this->code === 410) {
            Redirect::query()->updateOrCreate(['from_path' => $this->from], ['to_path' => '', 'status_code' => 410, 'automatic' => false]);
        } else {
            Redirect::remember($this->from, $this->to, 301);
            Redirect::query()->where('from_path', $this->from)->update(['automatic' => false]);
        }

        $this->reset('from', 'to', 'code');
        unset($this->redirects);
        $this->dispatch('toast', message: 'Redirection enregistrée.', type: 'success');
    }

    public function delete(int $id): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        Redirect::query()->whereKey($id)->first()?->delete();
        unset($this->redirects);
        $this->dispatch('toast', message: 'Redirection supprimée.', type: 'success');
    }

    public function render()
    {
        return view('livewire.admin.seo.redirects');
    }
}
