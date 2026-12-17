<?php

namespace App\Observers;

use App\Models\Property;
use App\Support\HomeCache;

/**
 * Invalide le cache de l'accueil dès qu'une annonce change.
 * (Les ajouts de photos et les miniatures générées sont gérés dans AppServiceProvider.)
 */
class PropertyObserver
{
    public function saved(Property $property): void
    {
        HomeCache::flush();
    }

    public function deleted(Property $property): void
    {
        HomeCache::flush();
    }

    public function restored(Property $property): void
    {
        HomeCache::flush();
    }
}
