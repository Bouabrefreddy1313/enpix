<?php

namespace App\Services;

use App\Enums\PropertyStatus;
use App\Models\Property;
use Illuminate\Support\Facades\DB;

class PropertyService
{
    /**
     * Duplique une annonce (données + médias) en brouillon.
     * Slug et référence sont régénérés automatiquement par le modèle.
     */
    public function duplicate(Property $source): Property
    {
        $source->loadMissing('media');

        $copy = DB::transaction(function () use ($source) {
            $copy = $source->replicate([
                'slug', 'reference', 'views_count', 'published_at', 'created_at', 'updated_at', 'deleted_at',
            ]);

            $copy->title = mb_substr($source->title.' (copie)', 0, 150);
            $copy->status = PropertyStatus::Brouillon;
            $copy->is_featured = false;
            $copy->views_count = 0;
            $copy->save();

            return $copy;
        });

        // Copie physique des fichiers (les conversions sont régénérées en file d'attente)
        foreach ($source->media->sortBy('order_column') as $media) {
            $media->copy($copy, $media->collection_name);
        }

        return $copy;
    }

    public function changeStatus(Property $property, PropertyStatus $status): Property
    {
        $property->status = $status; // published_at est posé automatiquement (Property::saving)
        $property->save();

        return $property;
    }

    public function toggleFeatured(Property $property): Property
    {
        $property->is_featured = ! $property->is_featured;
        $property->save();

        return $property;
    }
}
