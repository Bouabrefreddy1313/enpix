<?php

namespace App\Models;

use App\Enums\PricePeriod;
use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\File;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[\Illuminate\Database\Eloquent\Attributes\ObservedBy(\App\Observers\PropertyObserver::class)]
class Property extends Model implements HasMedia
{
    /** @use HasFactory<\Database\Factories\PropertyFactory> */
    use HasFactory, InteractsWithMedia, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'title',
        'slug',
        'type',
        'transaction',
        'price',
        'price_period',
        'city',
        'commune',
        'quartier',
        'address',
        'latitude',
        'longitude',
        'bedrooms',
        'bathrooms',
        'living_rooms',
        'surface_m2',
        'furnished',
        'features',
        'description',
        'status',
        'is_featured',
        'published_at',
    ];

    protected $attributes = [
        'city' => 'Abidjan',
        'status' => 'brouillon',
        'is_featured' => false,
        'furnished' => false,
        'views_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => PropertyType::class,
            'transaction' => TransactionType::class,
            'price_period' => PricePeriod::class,
            'status' => PropertyStatus::class,
            'price' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'bedrooms' => 'integer',
            'bathrooms' => 'integer',
            'living_rooms' => 'integer',
            'surface_m2' => 'integer',
            'furnished' => 'boolean',
            'features' => 'array',
            'is_featured' => 'boolean',
            'views_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /* -----------------------------------------------------------------
     |  Cycle de vie : slug, référence, date de publication
     | -----------------------------------------------------------------
     */
    protected static function booted(): void
    {
        static::creating(function (Property $property) {
            if (blank($property->slug)) {
                $property->slug = static::uniqueSlug($property->title);
            }
        });

        static::created(function (Property $property) {
            if (blank($property->reference)) {
                $property->reference = static::makeReference($property->id);
                $property->saveQuietly();
            }
        });

        // Première publication → notifier les clients dont les favoris correspondent (push, optionnel)
        static::created(function (Property $property) {
            if ($property->published_at !== null) {
                static::notifyMatchingFavorites($property);
            }
        });

        static::updated(function (Property $property) {
            if ($property->wasChanged('published_at') && $property->getOriginal('published_at') === null && $property->published_at !== null) {
                static::notifyMatchingFavorites($property);
            }
        });

        static::saving(function (Property $property) {
            // Date de publication posée automatiquement au premier passage en "publié"
            if ($property->status === PropertyStatus::Publie && $property->published_at === null) {
                $property->published_at = now();
            }

            // Une vente n'a pas de périodicité
            if ($property->transaction === TransactionType::Vente) {
                $property->price_period = null;
            }
        });
    }

    protected static function notifyMatchingFavorites(Property $property): void
    {
        if (config('immo.push.notify_favorites')) {
            \App\Jobs\NotifyMatchingFavorites::dispatch($property->id)->afterCommit();
        }
    }

    public static function makeReference(int $id): string
    {
        return sprintf(
            '%s-%s',
            config('immo.reference_prefix', 'IMM'),
            str_pad((string) $id, (int) config('immo.reference_padding', 4), '0', STR_PAD_LEFT),
        );
    }

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'annonce';
        $slug = $base;
        $i = 2;

        while (static::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /* -----------------------------------------------------------------
     |  Relations
     | -----------------------------------------------------------------
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /** Tous les messages échangés à propos de ce bien (toutes conversations confondues). */
    public function messages(): HasManyThrough
    {
        return $this->hasManyThrough(Message::class, Conversation::class);
    }

    /** Utilisateurs ayant ajouté ce bien en favori. */
    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites')->withTimestamps();
    }

    public function visits(): HasMany
    {
        return $this->hasMany(PageVisit::class);
    }

    /* -----------------------------------------------------------------
     |  Scopes
     | -----------------------------------------------------------------
     */

    /** Annonces visibles publiquement. */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', PropertyStatus::Publie)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    #[Scope]
    protected function featured(Builder $query): void
    {
        $query->where('is_featured', true);
    }

    /**
     * Données nécessaires à <x-property-card> sans N+1 : couverture + 4 photos max
     * par annonce (limite par parent, MySQL 8+) et présence d'une vidéo.
     */
    #[Scope]
    protected function forCards(Builder $query): void
    {
        $query
            ->with(['media' => fn ($q) => $q
                ->whereIn('collection_name', ['cover', 'images'])
                ->orderByRaw("case when collection_name = 'cover' then 0 else 1 end")
                ->orderBy('order_column')
                ->limit(5)])
            ->withExists(['media as has_video' => fn ($q) => $q->where('collection_name', 'videos')]);
    }

    /**
     * Filtres de recherche. Clés reconnues (toutes optionnelles) :
     *  q, type, transaction, commune, city, min_price, max_price, bedrooms (1-3 exact, 4 = 4 et plus),
     *  furnished (bool), features (array : tous requis), sort (recent|price_asc|price_desc|popular).
     * Sans clé "sort", aucun tri n'est appliqué (l'appelant gère son propre ordre).
     *
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '' && $value !== []);

        $query
            ->when(is_string($filters['q'] ?? null) ? $filters['q'] : null, function (Builder $q, string $term) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($term)).'%';
                $q->where(fn (Builder $sub) => $sub
                    ->where('title', 'like', $like)
                    ->orWhere('reference', 'like', $like)
                    ->orWhere('commune', 'like', $like)
                    ->orWhere('quartier', 'like', $like));
            })
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->whereIn('type', (array) $type))
            ->when($filters['transaction'] ?? null, fn (Builder $q, $transaction) => $q->where('transaction', $transaction))
            ->when($filters['commune'] ?? null, fn (Builder $q, $commune) => $q->whereIn('commune', (array) $commune))
            ->when($filters['city'] ?? null, fn (Builder $q, $city) => $q->where('city', $city))
            ->when($filters['min_price'] ?? null, fn (Builder $q, $min) => $q->where('price', '>=', (int) $min))
            ->when($filters['max_price'] ?? null, fn (Builder $q, $max) => $q->where('price', '<=', (int) $max))
            // 1, 2, 3 = nombre exact ; 4 = "4 et plus"
            ->when($filters['bedrooms'] ?? null, fn (Builder $q, $rooms) => (int) $rooms >= 4
                ? $q->where('bedrooms', '>=', 4)
                : $q->where('bedrooms', (int) $rooms))
            ->when(array_key_exists('furnished', $filters), fn (Builder $q) => $q->where('furnished', filter_var($filters['furnished'], FILTER_VALIDATE_BOOLEAN)))
            ->when($filters['features'] ?? null, function (Builder $q, $features) {
                foreach ((array) $features as $feature) {
                    $q->whereJsonContains('features', $feature);
                }
            });

        if (! isset($filters['sort'])) {
            return;
        }

        match ($filters['sort']) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'popular' => $query->orderByDesc('views_count'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };
    }

    /* -----------------------------------------------------------------
     |  Accessors
     | -----------------------------------------------------------------
     */

    /** "150 000 FCFA / mois" — espaces insécables pour éviter les retours à la ligne. */
    protected function formattedPrice(): Attribute
    {
        return Attribute::get(function (): string {
            $amount = number_format((int) $this->price, 0, ',', "\u{00A0}").("\u{00A0}".config('immo.currency', 'FCFA'));

            return $this->price_period
                ? $amount."\u{00A0}/ ".$this->price_period->suffix()
                : $amount;
        });
    }

    /** "Cocody, Riviera 3" */
    protected function location(): Attribute
    {
        return Attribute::get(fn (): string => collect([$this->commune, $this->quartier])->filter()->join(', '));
    }

    public function isPublished(): bool
    {
        return $this->status === PropertyStatus::Publie
            && $this->published_at !== null
            && $this->published_at->isPast();
    }

    /**
     * Visible sur le site (fiche accessible) : publiée, réservée, louée ou vendue — jamais un brouillon.
     * Les biens loués / vendus restent consultables pour ne pas casser les liens partagés.
     */
    public function isPubliclyVisible(): bool
    {
        return $this->status !== PropertyStatus::Brouillon
            && $this->published_at !== null
            && $this->published_at->isPast();
    }

    /** URL de l'image principale (cover, sinon première image), conversion au choix. */
    public function coverUrl(string $conversion = 'card'): ?string
    {
        $media = $this->getFirstMedia('cover') ?? $this->getFirstMedia('images');

        return ($media ? \App\Support\MediaUrl::available($media, [$conversion]) : null) ?: null;
    }

    /* -----------------------------------------------------------------
     |  Médias
     | -----------------------------------------------------------------
     */
    public function registerMediaCollections(): void
    {
        $imageMimes = config('immo.media.image_mimes');
        $imageMaxBytes = config('immo.media.image_max_kb') * 1024;
        $videoMaxBytes = config('immo.media.video_max_kb') * 1024;

        $this->addMediaCollection('cover')
            ->singleFile()
            ->acceptsMimeTypes($imageMimes)
            ->acceptsFile(fn (File $file) => $file->size <= $imageMaxBytes);

        $this->addMediaCollection('images')
            ->acceptsMimeTypes($imageMimes)
            ->acceptsFile(fn (File $file) => $file->size <= $imageMaxBytes);

        $this->addMediaCollection('videos')
            ->acceptsMimeTypes(config('immo.media.video_mimes'))
            ->acceptsFile(fn (File $file) => $file->size <= $videoMaxBytes);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->performOnCollections('cover', 'images')
            ->fit(Fit::Crop, 400, 300)
            ->format('webp')
            ->quality(80);

        $this->addMediaConversion('card')
            ->performOnCollections('cover', 'images')
            ->fit(Fit::Crop, 800, 600)
            ->format('webp')
            ->quality(82);

        $this->addMediaConversion('large')
            ->performOnCollections('cover', 'images')
            ->fit(Fit::Max, 1600, 1600)
            ->format('webp')
            ->quality(85);

        // Mini-image (≈ 300 octets) affichée floutée pendant le chargement des cartes
        $this->addMediaConversion('tiny')
            ->performOnCollections('cover', 'images')
            ->fit(Fit::Crop, 24, 18)
            ->format('webp')
            ->quality(40);

        // Aperçu de partage (Open Graph : WhatsApp, Facebook…) : 1200×630 en JPEG, format le plus compatible
        $this->addMediaConversion('og')
            ->performOnCollections('cover', 'images')
            ->fit(Fit::Crop, 1200, 630)
            ->format('jpg')
            ->quality(80);

        // Poster des vidéos. Par défaut, il est capturé par le navigateur de l'admin à l'envoi
        // (PropertyMediaService::storeVideoPoster). Si ffmpeg est installé sur le serveur (FFMPEG_PATH),
        // il est extrait de la vidéo pour celles qui n'en ont pas : sans ffmpeg, aucune tâche vouée à l'échec.
        if (self::ffmpegAvailable() && ! $media?->getCustomProperty('poster_from_browser')) {
            $this->addMediaConversion('poster')
                ->performOnCollections('videos')
                ->extractVideoFrameAtSecond(1)
                ->fit(Fit::Max, 1280, 1280)
                ->format('webp')
                ->quality(80);
        }
    }

    /** ffmpeg est-il présent sur le serveur (extraction des posters vidéo) ? */
    public static function ffmpegAvailable(): bool
    {
        static $available = null;

        return $available ??= is_file((string) config('media-library.ffmpeg_path'))
            && is_file((string) config('media-library.ffprobe_path'));
    }
}
