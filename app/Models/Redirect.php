<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Redirection 301 / 302 / 410 d'une ancienne URL (chemin sans domaine, en minuscules).
 * Appliquée par le middleware App\Http\Middleware\HandleRedirects, gérée dans Admin → SEO → Redirections.
 */
class Redirect extends Model
{
    public const CACHE_KEY = 'seo:redirects';

    protected $fillable = ['from_path', 'to_path', 'status_code', 'automatic'];

    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'automatic' => 'boolean',
            'hits' => 'integer',
            'last_hit_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Redirect $redirect) {
            $redirect->from_path = self::normalize($redirect->from_path);
        });

        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /** "/Annonces/Villa/" → "/annonces/villa" */
    public static function normalize(string $path): string
    {
        $path = '/'.ltrim((string) parse_url($path, PHP_URL_PATH), '/');

        return Str::lower(rtrim($path, '/')) ?: '/';
    }

    /**
     * Enregistre (ou met à jour) une redirection automatique. Évite les chaînes : les redirections
     * qui pointaient vers l'ancienne adresse sont mises à jour vers la nouvelle.
     */
    public static function remember(string $from, string $to, int $code = 301): void
    {
        $from = self::normalize($from);
        $toPath = self::normalize($to);

        if ($from === $toPath) {
            return;
        }

        self::query()->where('to_path', $from)->update(['to_path' => $to]);
        self::query()->where('from_path', $toPath)->delete(); // la nouvelle adresse redevient valide

        self::query()->updateOrCreate(['from_path' => $from], ['to_path' => $to, 'status_code' => $code, 'automatic' => true]);
    }

    /** @return array<string, array{to: string, code: int}> table chemin => cible (en cache) */
    public static function map(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => self::query()
            ->get(['from_path', 'to_path', 'status_code'])
            ->mapWithKeys(fn (Redirect $r) => [$r->from_path => ['to' => $r->to_path, 'code' => $r->status_code]])
            ->all());
    }
}
