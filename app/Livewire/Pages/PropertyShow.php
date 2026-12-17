<?php

namespace App\Livewire\Pages;

use App\Enums\PropertyType;
use App\Enums\TransactionType;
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
 * Fiche détaillée d'une annonce : /annonces/{slug}
 */
#[Layout('layouts::app-mobile')]
class PropertyShow extends Component
{
    use HandlesFavorites;

    public Property $property;

    public function mount(Property $property): void
    {
        // Seules les annonces publiées sont publiques ; l'admin et le vendeur propriétaire voient un aperçu
        abort_unless($property->isPubliclyVisible() || auth()->user()?->isAdmin() || $property->isOwnedBy(auth()->user()), 404);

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

        return $media->map(function ($m, $i) {
            if ($m->collection_name === 'videos') {
                $poster = $m->hasGeneratedConversion('poster') ? \App\Support\MediaUrl::conversion($m, 'poster') : null;

                return ['type' => 'video', 'thumb' => $poster, 'srcset' => '', 'src' => \App\Support\MediaUrl::video($m), 'poster' => $poster, 'alt' => 'Vidéo — '.$this->property->title];
            }

            return [
                'type' => 'image',
                'thumb' => \App\Support\MediaUrl::available($m, ['card']),
                'srcset' => \App\Support\ResponsiveImage::srcset($m),
                'src' => \App\Support\MediaUrl::available($m, ['large']),
                'poster' => null,
                'alt' => $this->property->title.' — photo '.($i + 1),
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

    /* ======================== SEO ======================== */

    protected function seoDescription(): string
    {
        $p = $this->property;

        $parts = array_filter([
            $p->type->label().' '.mb_strtolower($p->transaction->label()).' à '.$p->location,
            $p->formatted_price,
            $p->type->hasRooms() && $p->bedrooms ? $p->bedrooms.' ch.' : null,
            $p->surface_m2 ? number_format($p->surface_m2, 0, ',', ' ').' m²' : null,
            $p->furnished ? 'meublé' : null,
        ]);

        return Str::limit(implode(' · ', $parts).'. '.Str::squish($p->description), 155);
    }

    /** Données structurées schema.org (RealEstateListing). */
    protected function jsonLd(): array
    {
        $p = $this->property;
        $images = collect($this->gallery)->where('type', 'image')->pluck('src')->take(6)->values()->all();

        $place = array_filter([
            '@type' => match ($p->type) {
                PropertyType::Appartement, PropertyType::Studio => 'Apartment',
                PropertyType::Maison, PropertyType::Villa => 'SingleFamilyResidence',
                default => 'Place',
            },
            'name' => $p->title,
            'numberOfBedrooms' => $p->type->hasRooms() ? $p->bedrooms : null,
            'numberOfBathroomsTotal' => $p->type->hasRooms() ? $p->bathrooms : null,
            'floorSize' => $p->surface_m2 ? ['@type' => 'QuantitativeValue', 'value' => $p->surface_m2, 'unitCode' => 'MTK'] : null,
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $p->quartier,
                'addressLocality' => $p->commune,
                'addressRegion' => $p->city,
                'addressCountry' => 'CI',
            ],
            'geo' => $p->latitude && $p->longitude
                ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $p->latitude, 'longitude' => (float) $p->longitude]
                : null,
        ], fn ($v) => $v !== null);

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'RealEstateListing',
            'name' => $p->title,
            'description' => Str::limit(Str::squish($p->description), 500),
            'url' => route('properties.show', $p),
            'image' => $images ?: null,
            'datePosted' => $p->published_at?->toIso8601String(),
            'identifier' => $p->reference,
            'offers' => [
                '@type' => 'Offer',
                'price' => $p->price,
                'priceCurrency' => 'XOF', // franc CFA (UEMOA)
                'availability' => $p->status->value === 'publie' ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut',
                'businessFunction' => $p->transaction === TransactionType::Location
                    ? 'http://purl.org/goodrelations/v1#LeaseOut'
                    : 'http://purl.org/goodrelations/v1#Sell',
            ],
            'about' => $place,
        ], fn ($v) => $v !== null);
    }

    public function render()
    {
        $cover = $this->property->getFirstMedia('cover') ?? $this->property->getFirstMedia('images');

        return view('livewire.pages.property-show', [
            'meta' => [
                'description' => $this->seoDescription(),
                'image' => ($cover ? \App\Support\MediaUrl::available($cover, ['og', 'large']) : null),
                'jsonLd' => $this->jsonLd(),
            ],
        ])
            ->title($this->property->title.' – '.$this->property->formatted_price)
            ->layoutData(['immersive' => true]);
    }
}
