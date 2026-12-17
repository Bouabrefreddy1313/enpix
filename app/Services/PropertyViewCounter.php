<?php

namespace App\Services;

use App\Http\Middleware\EnsureVisitorId;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Jenssegers\Agent\Agent;

/**
 * Incrémente views_count au plus une fois par visiteur, par annonce et par jour.
 * Les robots (y compris les aperçus de liens WhatsApp / Facebook) et l'admin ne sont pas comptés.
 */
class PropertyViewCounter
{
    public function record(Property $property, Request $request): bool
    {
        if ($request->user()?->isAdmin()) {
            return false;
        }

        $agent = new Agent;
        $agent->setUserAgent((string) $request->userAgent());

        if ($request->userAgent() === null || $agent->isRobot()) {
            return false;
        }

        $visitor = $request->attributes->get(EnsureVisitorId::ATTRIBUTE)
            ?? hash('sha256', $request->ip().'|'.$request->userAgent());

        $key = sprintf('property-view:%d:%s:%s', $property->id, $visitor, today()->toDateString());

        // Cache::add est atomique : true seulement si la clé n'existait pas encore aujourd'hui
        if (! Cache::add($key, true, now()->endOfDay())) {
            return false;
        }

        // Requête directe : n'altère pas updated_at
        DB::table('properties')->where('id', $property->id)->increment('views_count');
        $property->views_count++;
        $property->syncOriginalAttribute('views_count');

        return true;
    }
}
