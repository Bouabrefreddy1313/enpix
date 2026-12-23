<?php

namespace App\Livewire\Pages;

use App\Enums\PropertyStatus;
use App\Models\Guide;
use App\Services\Seo\LandingPage;
use App\Services\Seo\SeoService;
use App\Livewire\Concerns\HandlesFavorites;
use App\Models\Conversation;
use App\Models\Property;
use App\Services\ConversationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Fiche détaillée d'une annonce : /annonce/{slug}-{référence}
 */
#[Layout('layouts::app-mobile')]
class PropertyShow extends Component
{
    use HandlesFavorites;

    public Property $property;

    public function mount(Property $property): void
    {
        // Visibilité (publiée, louée < 60 jours, aperçu propriétaire / admin) : EnsureListingAvailable (301 / 410)

        // « Vus récemment » (compte connecté ; l'historique d'un invité est gardé par le navigateur)
        if (auth()->check() && $property->isPubliclyVisible()) {
            app(\App\Services\RecentlyViewed::class)->record(auth()->user(), $property);
        }
        $this->property = $property;

        // Le compteur de vues est mis à jour par TrackVisit::terminate(), après l'envoi de la page
    }

    /* ======================== Médias ======================== */

    /**
     * Éléments de la galerie (photos puis vidéos) — partagés avec la lightbox GLightbox.
     *
     * @return list<array{type: string, thumb: ?string, src: string, poster: ?string, alt: string}>
     */
    #[Computed]
    public function gallery(): array
    {
        $media = $this->property->media()
            ->whereIn('collection_name', ['cover', 'images', 'videos'])
            ->orderByRaw("case collection_name when 'cover' then 0 when 'images' then 1 else 2 end")
            ->orderBy('order_column')
            ->get();

        $p = $this->property;
        $kind = trim($p->type->label().' '.($p->roomsLabel() ?? ''));
        $photo = 0;

        return $media->map(function ($m) use ($p, $kind, &$photo) {
            if ($m->collection_name === 'videos') {
                $poster = $m->hasGeneratedConversion('poster') ? \App\Support\MediaUrl::conversion($m, 'poster') : null;

                return ['type' => 'video', 'thumb' => $poster, 'srcset' => '', 'src' => \App\Support\MediaUrl::video($m), 'poster' => $poster, 'alt' => 'Vidéo — '.$p->title, 'caption' => null];
            }

            $caption = ($c = $m->getCustomProperty('caption')) ? (config('location.photo_captions')[$c] ?? $c) : null;

            return [
                'type' => 'image',
                'thumb' => \App\Support\MediaUrl::available($m, ['card']),
                'srcset' => \App\Support\ResponsiveImage::srcset($m),
                'src' => \App\Support\MediaUrl::available($m, ['large']),
                'poster' => null,
                // Texte alternatif : saisi par l'admin, sinon « Appartement 3 pièces à louer à Cocody, Angré – salon »
                'alt' => $m->getCustomProperty('alt') ?: $kind.' à louer à '.$p->location.' – '.($caption ? mb_strtolower($caption) : 'photo '.(++$photo)),
                'caption' => $caption,
                'width' => $m->getCustomProperty('width'),
                'height' => $m->getCustomProperty('height'),
            ];
        })->values()->all();
    }

    /* ======================== Suivre l'annonceur ======================== */

    /**
     * Le bouton « Suivre » n'apparaît que pour une annonce de vendeur (pas de l'agence),
     * pour un invité ou un client — jamais pour le vendeur lui-même. L'identité n'est jamais montrée.
     */
    #[Computed]
    public function canFollow(): bool
    {
        $user = auth()->user();

        return $this->property->user_id !== null
            && ($user === null || ($user->isClient() && ! $this->property->isOwnedBy($user)))
            && \App\Models\User::role(\App\Models\User::ROLE_SELLER)->whereKey($this->property->user_id)->exists();
    }

    #[Computed]
    public function isFollowing(): bool
    {
        return auth()->check()
            && auth()->user()->followedSellers()->whereKey($this->property->user_id)->exists();
    }

    public function toggleFollow(): void
    {
        if (! auth()->check()) {
            $this->dispatch('open-auth-modal');

            return;
        }

        abort_unless($this->canFollow, 403);

        $changes = auth()->user()->followedSellers()->toggle($this->property->user_id);
        $following = $changes['attached'] !== [];
        unset($this->isFollowing);

        $this->dispatch('toast',
            message: $following ? 'C\'est noté : vous serez alerté des nouvelles annonces de cet annonceur.' : 'Vous ne suivez plus cet annonceur.',
            type: $following ? 'success' : 'info');
    }

    /* ======================== Discuter ======================== */

    public function startConversation(ConversationService $conversations): void
    {
        if (! auth()->check()) {
            $this->dispatch('open-auth-modal', action: 'chat', property_id: $this->property->id);

            return;
        }

        $this->authorize('start', [Conversation::class, $this->property]);

        $conversation = $conversations->open(auth()->user(), $this->property);

        if (Route::has('conversations.show')) {
            $this->redirectRoute('conversations.show', $conversation, navigate: true);

            return;
        }

        $this->dispatch('toast', message: 'Conversation ouverte. La messagerie arrive très bientôt.', type: 'info');
    }

    /**
     * « Programmer une visite » (logements EnPix avec visite à prix réduit) : ouvre la discussion avec un
     * message pré-rempli et compte la demande de visite (tableau de bord admin).
     */
    public function requestVisit(ConversationService $conversations): void
    {
        if (! auth()->check()) {
            $this->dispatch('open-auth-modal', action: 'chat', property_id: $this->property->id);

            return;
        }

        $this->authorize('start', [Conversation::class, $this->property]);

        $conversation = $conversations->open(auth()->user(), $this->property);
        $conversation->forceFill(['visit_requested_at' => $conversation->visit_requested_at ?? now()])->save();

        $this->redirect(route('conversations.show', $conversation).'?visite=1', navigate: true);
    }

    /* ======================== Maillage interne ======================== */

    /**
     * Liens vers la commune, le quartier, le type, le type + pièces dans la commune.
     *
     * @return list<array{label: string, url: string}>
     */
    #[Computed]
    public function landingLinks(): array
    {
        $p = $this->property;
        $commune = LandingPage::communeSlug($p->commune);
        $type = $p->type->isRentable() ? $p->type : null;
        $links = [];

        if ($commune) {
            $links[] = new LandingPage($commune);

            $quartierSlug = Str::slug((string) $p->quartier);
            if ($p->quartier && isset(LandingPage::quartiersOf($commune)[$quartierSlug])) {
                $links[] = new LandingPage($commune, null, null, $p->quartier, $quartierSlug);
            }

            if ($type) {
                $links[] = new LandingPage($commune, $type);
                if ($type->hasRoomVariants() && $p->rooms >= 2) {
                    $links[] = new LandingPage($commune, $type, min(5, $p->rooms));
                }
            }
        }

        if ($type) {
            $links[] = new LandingPage(null, $type);
        }

        return array_map(fn (LandingPage $page) => ['label' => $page->subject().' à louer '.$page->place(), 'url' => $page->url()], $links);
    }

    #[Computed]
    public function guides(): Collection
    {
        $landing = LandingPage::forProperty($this->property);

        return Guide::forLocation($this->property->commune, [$landing->path(), (new LandingPage($landing->communeSlug))->path()], 2);
    }

    public function isRented(): bool
    {
        return $this->property->status === PropertyStatus::Loue;
    }

    public function render(SeoService $seo)
    {
        $data = $seo->property($this->property);

        return view('livewire.pages.property-show', ['seo' => $data])
            ->layoutData(['immersive' => true, 'seoData' => $data, 'title' => $data->title]);
    }
}
