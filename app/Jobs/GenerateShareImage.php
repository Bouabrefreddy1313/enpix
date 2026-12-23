<?php

namespace App\Jobs;

use App\Models\Property;
use App\Services\ShareImageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Régénère l'image de partage d'une annonce publiée après une modification (sinon générée à la demande). */
class GenerateShareImage implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $uniqueFor = 300;

    public function __construct(public int $propertyId) {}

    public function uniqueId(): string
    {
        return (string) $this->propertyId;
    }

    public function handle(ShareImageService $images): void
    {
        $property = Property::query()->find($this->propertyId);

        if ($property?->isPubliclyVisible() && ($property->getFirstMedia('cover') || $property->getFirstMedia('images'))) {
            $images->ensure($property);
        }
    }
}
