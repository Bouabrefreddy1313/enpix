<?php

namespace App\Models;

use App\Enums\GuideCategory;
use App\Services\Seo\SeoData;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Guide (article) : quartiers, conseils locataires, démarches. Corps en Markdown,
 * rendu côté serveur avec sommaire automatique (ancres sur les titres ##).
 */
class Guide extends Model implements HasMedia
{
    use InteractsWithMedia, SoftDeletes;

    protected $fillable = [
        'title', 'slug', 'category', 'excerpt', 'body', 'author_id', 'status', 'published_at',
        'seo_title', 'seo_description', 'faq', 'related_paths',
    ];

    protected function casts(): array
    {
        return [
            'category' => GuideCategory::class,
            'published_at' => 'datetime',
            'faq' => 'array',
            'related_paths' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Guide $guide) {
            $guide->slug = Str::slug($guide->slug ?: $guide->title);

            if ($guide->status === 'publie' && ! $guide->published_at) {
                $guide->published_at = now();
            }
        });

        // Slug modifié sur un guide publié : 301 de l'ancienne adresse
        static::updating(function (Guide $guide) {
            if ($guide->isDirty('slug') && $guide->getOriginal('published_at')) {
                Redirect::remember('/guide/'.$guide->getOriginal('slug'), '/guide/'.$guide->slug);
            }
        });

        static::saved(fn () => Cache::forget('sitemap:guides'));
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', 'publie')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->status === 'publie' && $this->published_at !== null && $this->published_at->lte(now());
    }

    public function url(): string
    {
        return route('guides.show', $this->slug);
    }

    public function categoryLabel(): ?string
    {
        return $this->category?->label();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('og')->fit(\Spatie\Image\Enums\Fit::Crop, 1200, 630)->format('jpg')->nonQueued();
        $this->addMediaConversion('card')->fit(\Spatie\Image\Enums\Fit::Crop, 640, 360)->format('webp')->nonQueued();
    }

    public function coverUrl(string $conversion = 'og'): ?string
    {
        $media = $this->getFirstMedia('cover');

        return $media ? $media->getFullUrl($media->hasGeneratedConversion($conversion) ? $conversion : '') : null;
    }

    public function plainText(): string
    {
        return trim(preg_replace('/\s+/u', ' ', strip_tags($this->renderedBody())));
    }

    public function wordCount(): int
    {
        return str_word_count(Str::ascii($this->plainText()));
    }

    /** Temps de lecture (≈ 200 mots / minute). */
    public function readingMinutes(): int
    {
        return max(1, (int) ceil($this->wordCount() / 200));
    }

    public function metaDescription(): string
    {
        return SeoData::limit($this->seo_description ?: ($this->excerpt ?: $this->plainText()), SeoData::DESCRIPTION_MAX);
    }

    /** HTML du corps (Markdown, HTML brut désactivé) avec id sur les titres ## et ###. */
    public function renderedBody(): string
    {
        return $this->rendered()['html'];
    }

    /** @return list<array{id: string, text: string, level: int}> */
    public function tableOfContents(): array
    {
        return $this->rendered()['toc'];
    }

    /** @var array{html: string, toc: list<array{id: string, text: string, level: int}>}|null */
    private ?array $renderCache = null;

    private function rendered(): array
    {
        if ($this->renderCache !== null) {
            return $this->renderCache;
        }

        $html = (string) (new GithubFlavoredMarkdownConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]))->convert((string) $this->body);

        $toc = [];
        $used = [];

        $html = preg_replace_callback('#<h([23])>(.*?)</h\1>#s', function ($m) use (&$toc, &$used) {
            $text = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES));
            $id = Str::slug($text) ?: 'section';
            $base = $id;
            $i = 2;
            while (isset($used[$id])) {
                $id = $base.'-'.$i++;
            }
            $used[$id] = true;
            $toc[] = ['id' => $id, 'text' => $text, 'level' => (int) $m[1]];

            return '<h'.$m[1].' id="'.$id.'">'.$m[2].'</h'.$m[1].'>';
        }, $html);

        return $this->renderCache = ['html' => $html, 'toc' => $toc];
    }

    /** Guides proches : même catégorie, puis les plus lus. */
    public function related(int $limit = 3)
    {
        return self::query()->published()->whereKeyNot($this->getKey())
            ->orderByRaw('category = ? desc', [$this->category?->value])
            ->orderByDesc('views_count')
            ->take($limit)->get(['id', 'title', 'slug', 'category', 'excerpt', 'published_at']);
    }

    /**
     * Guides liés à une page de location (pour l'annonce et les pages commune) :
     * related_paths contenant le chemin, puis guides citant la commune, puis conseils généraux.
     */
    public static function forLocation(?string $commune, array $paths = [], int $limit = 2)
    {
        return Cache::remember('guides:for:'.md5(($commune ?? '').implode('|', $paths)), 3600, function () use ($commune, $paths, $limit) {
            $guides = self::query()->published()
                ->where(function (Builder $q) use ($paths, $commune) {
                    foreach ($paths as $path) {
                        $q->orWhereJsonContains('related_paths', $path);
                    }
                    if ($commune) {
                        $q->orWhere('title', 'like', '%'.$commune.'%');
                    }
                })
                ->take($limit)->get(['id', 'title', 'slug', 'category', 'excerpt', 'published_at']);

            if ($guides->count() < $limit) {
                $guides = $guides->concat(self::query()->published()->whereNotIn('id', $guides->pluck('id'))
                    ->where('category', GuideCategory::Conseils->value)->orderByDesc('views_count')
                    ->take($limit - $guides->count())->get(['id', 'title', 'slug', 'category', 'excerpt', 'published_at']));
            }

            return $guides;
        });
    }
}
