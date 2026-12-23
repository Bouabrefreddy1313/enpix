<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Textes SEO rédigés par l'admin pour une page de location (/location/...) ou une page statique.
 * Champs vides = texte généré automatiquement (voir App\Services\Seo\LandingContent).
 */
class SeoPage extends Model
{
    protected $fillable = ['path', 'title', 'meta_description', 'h1', 'intro', 'bottom_content', 'faq', 'index'];

    protected function casts(): array
    {
        return [
            'faq' => 'array',
            'index' => 'boolean',
        ];
    }

    /** L'admin a rédigé un vrai texte (introduction ou contenu) : la page peut être indexée même avec peu d'annonces. */
    public function hasWrittenContent(): bool
    {
        return mb_strlen(trim(strip_tags((string) $this->intro.' '.(string) $this->bottom_content))) >= 150;
    }

    public static function forPath(string $path): ?self
    {
        return self::query()->where('path', $path)->first();
    }
}
