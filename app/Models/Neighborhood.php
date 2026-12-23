<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Fiche quartier réutilisable (saisie par l'admin) : affichée sur les annonces du quartier et sur
 * la page /location/{commune}/{quartier} (contenu unique pour le référencement).
 */
class Neighborhood extends Model
{
    protected $fillable = ['commune', 'name', 'slug', 'description', 'ambiance', 'highlights'];

    protected function casts(): array
    {
        return ['highlights' => 'array'];
    }

    protected static function booted(): void
    {
        static::saving(function (Neighborhood $n) {
            $n->slug = Str::slug($n->slug ?: $n->name);
        });
        static::saved(fn (Neighborhood $n) => Cache::forget(self::cacheKey($n->commune, $n->slug)));
        static::deleted(fn (Neighborhood $n) => Cache::forget(self::cacheKey($n->commune, $n->slug)));
    }

    private static function cacheKey(?string $commune, string $slug): string
    {
        return 'neighborhood:'.Str::slug((string) $commune).':'.$slug;
    }

    /** Fiche d'un quartier d'après la commune et le nom saisis sur l'annonce (mise en cache). */
    public static function for(?string $commune, ?string $quartier): ?self
    {
        if (blank($commune) || blank($quartier)) {
            return null;
        }

        $slug = Str::slug($quartier);

        return Cache::remember(self::cacheKey($commune, $slug), 3600, fn () => self::query()
            ->where('commune', $commune)->where('slug', $slug)->first()) ?: null;
    }

    public function hasContent(): bool
    {
        return filled($this->description) || filled($this->ambiance) || ! empty($this->highlights);
    }
}
