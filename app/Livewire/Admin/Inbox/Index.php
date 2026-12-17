<?php

namespace App\Livewire\Admin\Inbox;

use App\Models\Conversation;
use App\Models\Property;
use App\Support\Chat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * /admin/messages — boîte de réception de l'agence : liste | chat | infos.
 * Le chat (Inbox\Chat) et le panneau d'infos (Inbox\Details) sont des composants enfants.
 */
#[Layout('layouts::admin')]
#[Title('Messages')]
class Index extends Component
{
    public const TABS = [
        'toutes' => 'Toutes',
        'non-lues' => 'Non lues',
        'fermees' => 'Fermées',
    ];

    public const PAGE_SIZE = 30;

    /** Conversation ouverte (?c=12) — permet les liens directs depuis les notifications. */
    #[Url(as: 'c', except: null)]
    public ?int $selected = null;

    #[Url(as: 'onglet', except: 'toutes')]
    public string $tab = 'toutes';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'bien', except: '')]
    public string $property = '';

    public int $perPage = self::PAGE_SIZE;

    public function mount(): void
    {
        $this->authorize('viewAny', Conversation::class);

        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'toutes';
        }

        if ($this->selected && ! Conversation::query()->whereKey($this->selected)->exists()) {
            $this->selected = null;
        }
    }

    /** Écouteurs dépendants du mode (temps réel ou polling, voir CHAT_DRIVER). */
    public function getListeners(): array
    {
        $listeners = [
            'conversation-updated' => 'refreshList',
            'unread-changed' => 'refreshList',
        ];

        if (Chat::realtime()) {
            $listeners['echo-private:admin.inbox,.message.sent'] = 'refreshList';
            $listeners['echo-private:admin.inbox,.conversation.started'] = 'refreshList';
        }

        return $listeners;
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['tab', 'search', 'property'], true)) {
            $this->perPage = self::PAGE_SIZE;
        }
    }

    public function select(int $id): void
    {
        $this->selected = Conversation::query()->findOrFail($id)->id;
    }

    #[On('conversation-marked-unread')]
    public function deselect(): void
    {
        $this->selected = null;
        $this->refreshList();
    }

    public function refreshList(): void
    {
        unset($this->conversations, $this->counts, $this->total);
    }

    public function loadMore(): void
    {
        $this->perPage += self::PAGE_SIZE;
    }

    /* ======================== Données ======================== */

    private function query(): Builder
    {
        $term = trim($this->search);
        $digits = preg_replace('/\D/', '', $term);

        return Conversation::query()
            ->when($this->tab === 'non-lues', fn (Builder $q) => $q->where('admin_unread_count', '>', 0))
            ->when($this->tab === 'fermees', fn (Builder $q) => $q->where('status', 'fermee'))
            ->when($this->property !== '', fn (Builder $q) => $q->where('property_id', (int) $this->property))
            ->when($term !== '', function (Builder $q) use ($term, $digits) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';

                $q->where(function (Builder $q) use ($like, $digits) {
                    $q->whereHas('client', function (Builder $c) use ($like, $digits) {
                        $c->where('name', 'like', $like)->orWhere('email', 'like', $like);
                        if (strlen($digits) >= 4) {
                            // Recherche sur les chiffres seuls (anciens numéros stockés avec des espaces)
                            $c->orWhereRaw("replace(phone, ' ', '') like ?", ['%'.$digits.'%']);
                        }
                    })->orWhereHas('property', fn (Builder $p) => $p->withTrashed()->where('reference', 'like', $like));
                });
            });
    }

    #[Computed]
    public function conversations(): Collection
    {
        return $this->query()
            ->with([
                'client:id,name,phone,email,last_seen_at',
                'property' => fn ($q) => $q->select('id', 'title', 'reference', 'slug', 'deleted_at'),
                'property.media' => fn ($q) => $q->where('collection_name', 'cover'),
                'latestMessage.media',
            ])
            ->inboxOrder()
            ->take($this->perPage)
            ->get();
    }

    #[Computed]
    public function total(): int
    {
        return $this->query()->count();
    }

    /** @return array{toutes: int, non-lues: int, fermees: int} */
    #[Computed]
    public function counts(): array
    {
        return [
            'toutes' => Conversation::query()->count(),
            'non-lues' => Conversation::query()->where('admin_unread_count', '>', 0)->count(),
            'fermees' => Conversation::query()->where('status', 'fermee')->count(),
        ];
    }

    /** Biens ayant au moins une conversation (filtre). */
    #[Computed(persist: true, seconds: 120)]
    public function propertyOptions(): array
    {
        return Property::withTrashed()
            ->whereHas('conversations')
            ->orderBy('reference')
            ->get(['id', 'reference', 'title'])
            ->mapWithKeys(fn ($p) => [$p->id => $p->reference.' — '.\Illuminate\Support\Str::limit($p->title, 40)])
            ->all();
    }

    #[Computed]
    public function current(): ?Conversation
    {
        return $this->selected ? Conversation::query()->find($this->selected) : null;
    }

    public function render()
    {
        return view('livewire.admin.inbox.index')->layoutData(['fullBleed' => true]);
    }
}
