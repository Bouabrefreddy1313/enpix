<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Services\Seo\ListingAvailability;
use App\Services\ShareImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class ShareController extends Controller
{
    /** Lien court /l/{référence} (partages WhatsApp) → l'annonce, avec utm_source=whatsapp. */
    public function short(string $reference): RedirectResponse
    {
        $property = Property::withTrashed()->where('reference', strtoupper($reference))->first();

        if (! $property) {
            return redirect()->to(url('/location'), 301);
        }

        [$decision, $target] = ListingAvailability::decide($property);

        return redirect()->to(match ($decision) {
            ListingAvailability::SHOW => $property->url().'?utm_source=whatsapp&utm_medium=partage',
            ListingAvailability::REDIRECT => $target,
            default => url('/location'),
        }, 302);
    }

    /** Image 1080 × 1080 (générée à la demande, régénérée si l'annonce a changé). */
    public function image(string $reference, ShareImageService $images): Response
    {
        $property = Property::query()->where('reference', strtoupper($reference))->firstOrFail();
        abort_unless($property->isPubliclyVisible() || $property->status === \App\Enums\PropertyStatus::Loue, 404);

        $path = $images->ensure($property);

        return response(Storage::disk('public')->get($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
