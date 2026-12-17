<?php

namespace App\Livewire\Concerns;

use App\Models\Property;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;

/**
 * Favoris pour les pages publiques qui affichent des <x-property-card>.
 * Le cœur est géré côté Alpine (optimiste) : l'action ne re-rend pas la page.
 */
trait HandlesFavorites
{
    /** Ids des annonces favorites de l'utilisateur connecté (une seule requête par rendu). */
    #[Computed]
    public function favoriteIds(): array
    {
        return auth()->check()
            ? auth()->user()->favorites()->pluck('properties.id')->all()
            : [];
    }

    /**
     * @return bool|null true = ajouté, false = retiré, null = connexion requise
     */
    #[Renderless]
    public function toggleFavorite(int $propertyId): ?bool
    {
        if (! auth()->check()) {
            // Modal de connexion rapide : le bien est ajouté aux favoris juste après la connexion
            $this->dispatch('open-auth-modal', action: 'favorite', property_id: $propertyId);

            return null;
        }

        $property = Property::query()->published()->findOrFail($propertyId);
        $changes = auth()->user()->favorites()->toggle($property->id);
        $added = $changes['attached'] !== [];

        unset($this->favoriteIds);
        $this->dispatch('favorite-toggled', id: $property->id, added: $added);

        $this->dispatch('toast',
            message: $added ? 'Ajouté à vos favoris.' : 'Retiré de vos favoris.',
            type: $added ? 'success' : 'info',
        );

        return $added;
    }
}
