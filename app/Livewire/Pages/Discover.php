<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\HandlesFavorites;
use App\Models\Conversation;
use App\Models\Property;
use App\Services\ConversationService;
use App\Services\ShareImageService;
use App\Support\MediaUrl;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * /decouvrir — fil vertical plein écran des annonces avec vidéo (style Reels) : lecture de la vidéo visible
 * seulement, son coupé, pause au toucher, préchargement de la suivante (sauf économie de données).
 */
#[Layout('layouts::app-mobile')]
#[Title('Découvrir en vidéo')]
class Discover extends Component
{
    use HandlesFavorites;

    public const PAGE_SIZE = 6;

    #[Url(as: 'commune', except: '')]
    public string $commune = '';

    #[Url(as: 'budget', except: '')]
    public string $budget = '';

    public int $perPage = self::PAGE_SIZE;

    public function updated(string $name): void
    {
        if (in_array($name, ['commune', 'budget'], true)) {
            $this->perPage = self::PAGE_SIZE;
            $this->dispatch('discover-reset');
        }
    }

    private function query()
    {
        $commune = in_array($this->commune, config('immo.communes'), true) ? $this->commune : null;
        $budget = ctype_digit($this->budget) ? (int) $this->budget : null;

        return Property::query()->published()
            ->whereHas('media', fn ($q) => $q->where('collection_name', 'videos'))
            ->when($commune, fn ($q) => $q->where('commune', $commune))
            ->when($budget, fn ($q) => $q->where('price', '<=', $budget));
    }

    #[Computed]
    public function slides(): Collection
    {
        return $this->query()
            ->with(['media' => fn ($q) => $q->whereIn('collection_name', ['videos', 'cover', 'images'])->orderBy('order_column')])
            ->latest('published_at')
            ->take($this->perPage + 1)
            ->get()
            ->map(function (Property $p) {
                $video = $p->media->firstWhere('collection_name', 'videos');
                $cover = $p->media->firstWhere('collection_name', 'cover') ?? $p->media->firstWhere('collection_name', 'images');
                $poster = $video && $video->hasGeneratedConversion('poster') ? MediaUrl::conversion($video, 'poster')
                    : ($cover ? MediaUrl::available($cover, ['large', 'card']) : null);

                return (object) [
                    'property' => $p,
                    'video' => $video ? MediaUrl::video($video) : null,
                    'poster' => $poster,
                    'share' => [
                        'title' => $p->title,
                        'text' => 'Regarde ce logement à '.$p->commune.' : '.trim(html_entity_decode(strip_tags($p->formatted_price))).' – '.trim($p->type->label().' '.($p->roomsLabel() ?? '')).'.',
                        'url' => route('short', Str::lower((string) $p->reference)),
                        'image' => $cover ? ShareImageService::url($p) : null,
                    ],
                ];
            });
    }

    public function loadMore(): void
    {
        if ($this->slides->count() > $this->perPage) {
            $this->perPage += self::PAGE_SIZE;
            unset($this->slides);
        }
    }

    /** 💬 Discuter : ouvre la conversation (invité : modal de connexion, puis la conversation). */
    public function discuss(int $id, ConversationService $conversations): void
    {
        $property = Property::query()->published()->findOrFail($id);

        if (! auth()->check()) {
            $this->dispatch('open-auth-modal', action: 'chat', property_id: $property->id);

            return;
        }

        $this->authorize('start', [Conversation::class, $property]);
        $this->redirectRoute('conversations.show', $conversations->open(auth()->user(), $property), navigate: true);
    }

    public function render()
    {
        return view('livewire.pages.discover', ['slides' => $this->slides->take($this->perPage), 'hasMore' => $this->slides->count() > $this->perPage]);
    }
}
