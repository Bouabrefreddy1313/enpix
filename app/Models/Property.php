<?php

namespace App\Models;

use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Enums\AgencyFeeType;
use App\Enums\ElectricityMeter;
use App\Enums\Kitchen;
use App\Enums\LeaseDuration;
use App\Enums\WaterMeter;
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
        'rooms',
        'price',
        'nightly_price',
        'road_distance',
        'rainy_access',
        'transports',
        'nearby',
        'nearby_note',
        'deposit_months',
        'advance_months',
        'agency_fee_type',
        'agency_fee',
        'lease_duration',
        'available_from',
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
        'internal_toilets',
        'kitchen',
        'electricity_meter',
        'water_meter',
        'security',
        'parking',
        'floor',
        'car_access',
        'features',
        'description',
        'status',
        'is_featured',
        'published_at',
        'seo_title',
        'seo_description',
    ];

    protected $attributes = [
        'city' => 'Abidjan',
        'status' => 'brouillon',
        'is_featured' => false,
        'furnished' => false,
        'parking' => false,
        'lease_duration' => 'longue_duree',
        // Offre EnPix : jamais assignable en masse (hors $fillable), réservée à l'admin (PropertyPolicy::manageOffers)
        'offre_frais_reduits' => false,
        'offre_visite_reduite' => false,
        'views_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => PropertyType::class,
            'status' => PropertyStatus::class,
            'lease_duration' => LeaseDuration::class,
            'agency_fee_type' => AgencyFeeType::class,
            'kitchen' => Kitchen::class,
            'electricity_meter' => ElectricityMeter::class,
            'water_meter' => WaterMeter::class,
            'price' => 'integer',
            'nightly_price' => 'integer',
            'transports' => 'array',
            'nearby' => 'array',
            'offre_frais_reduits' => 'boolean',
            'offre_visite_reduite' => 'boolean',
            'offre_economie' => 'integer',
            'deposit_months' => 'integer',
            'advance_months' => 'integer',
            'agency_fee' => 'integer',
            'entry_cost' => 'integer',
            'rooms' => 'integer',
            'floor' => 'integer',
            'internal_toilets' => 'boolean',
            'parking' => 'boolean',
            'car_access' => 'boolean',
            'security' => 'array',
            'available_from' => 'date',
            'rented_at' => 'datetime',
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
            'submitted_at' => 'datetime',
            'validated_at' => 'datetime',
            'pending_changes' => 'array',
            'flags' => 'array',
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
                $property->slug = $property->seoSlug();
            }
        });

        // Slug SEO à jour quand le type, les pièces ou l'adresse changent ; l'ancienne URL d'une annonce
        // déjà publiée est redirigée en 301 (table redirects)
        static::updating(function (Property $property) {
            if ($property->isDirty(['type', 'rooms', 'commune', 'quartier'])) {
                $oldPath = $property->published_at ? '/'.ltrim(parse_url($property->url(), PHP_URL_PATH), '/') : null;
                $property->slug = $property->seoSlug();

                if ($oldPath && $property->reference) {
                    \App\Models\Redirect::remember($oldPath, '/annonce/'.$property->slug.'-'.Str::lower($property->reference));
                }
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

        static::saved(fn (Property $property) => static::refreshSeo($property));
        static::deleted(fn (Property $property) => static::refreshSeo($property, force: true));
        static::restored(fn (Property $property) => static::refreshSeo($property, force: true));

        static::saving(function (Property $property) {
            // Date de publication posée automatiquement au premier passage en "publié"
            if ($property->status === PropertyStatus::Publie && $property->published_at === null) {
                $property->published_at = now();
            }

            // Résidence meublée = courte durée (prix par nuit)
            if ($property->type === PropertyType::ResidenceMeublee) {
                $property->lease_duration = LeaseDuration::Courte;
            }

            // Pièces par défaut (studio = 1, chambre salon = 2)
            if ($property->rooms === null && $property->type?->defaultRooms()) {
                $property->rooms = $property->type->defaultRooms();
            }

            // Coût d'entrée stocké : filtre « coût d'entrée max » et tri « plus économiques à l'entrée ».
            // Économie EnPix figée une fois le logement loué (compteur « déjà X FCFA économisés »).
            $cost = \App\Services\CoutEntree::pour($property);
            $property->entry_cost = $cost['total'];
            if ($property->status !== PropertyStatus::Loue || $property->offre_economie === null || $property->isDirty(['price', 'offre_frais_reduits'])) {
                $property->offre_economie = $cost['savings'];
            }

            // Date de mise en location (annonce louée : en ligne N jours, puis redirection)
            if ($property->isDirty('status')) {
                $property->rented_at = $property->status === PropertyStatus::Loue ? ($property->rented_at ?? now()) : null;
            }
        });
    }

    /**
     * Publication, location, retrait ou changement d'adresse / de loyer : caches SEO vidés
     * (quartiers, statistiques des pages de location, sitemaps) et URL signalée à IndexNow.
     */
    protected static function refreshSeo(Property $property, bool $force = false): void
    {
        $relevant = ['status', 'published_at', 'slug', 'type', 'rooms', 'commune', 'quartier', 'price', 'entry_cost', 'deleted_at'];

        if (! $force && ! $property->wasChanged($relevant) && ! $property->wasRecentlyCreated) {
            return;
        }

        if (! $force && $property->wasRecentlyCreated && $property->status !== PropertyStatus::Publie) {
            return;
        }

        \Illuminate\Support\Facades\DB::afterCommit(function () use ($property) {
            \App\Services\Seo\LandingPage::forget();
            \App\Services\Seo\LandingContent::flush();
            \App\Services\Seo\SitemapGenerator::forget();

            if ($property->published_at) {
                \App\Jobs\PingIndexNow::for($property->url());
            }

            // Image de partage à jour (prix, quartier, avantage…) : régénérée en arrière-plan
            if ($property->status === PropertyStatus::Publie && ! $property->trashed()) {
                rescue(fn () => \App\Jobs\GenerateShareImage::dispatch($property->id), report: false);
            }
        });
    }

    protected static function notifyMatchingFavorites(Property $property): void
    {
        if (config('immo.push.new_listing_alerts')) {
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

    /**
     * Slug SEO : type, pièces, commune, quartier — ex. "appartement-3-pieces-cocody-angre".
     * L'URL publique y ajoute la référence (unique) : /annonce/appartement-3-pieces-cocody-angre-imm-0042.
     */
    public function seoSlug(): string
    {
        $parts = [$this->type?->label() ?? 'logement'];

        if ($this->rooms && $this->type?->hasRoomVariants()) {
            $parts[] = $this->rooms.' pieces';
        }

        return Str::limit(Str::slug(implode(' ', [...$parts, $this->commune, $this->quartier])), 120, '') ?: 'logement';
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Clé d'URL : "{slug}-{référence}" (unique grâce à la référence). */
    public function getRouteKey(): string
    {
        return $this->reference ? $this->slug.'-'.Str::lower($this->reference) : (string) $this->slug;
    }

    /**
     * Résout "{slug}-imm-0042" par la référence (le slug peut avoir changé), ou un ancien slug seul.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        return $this->resolveFromKey((string) $value, $this->newQuery())->first();
    }

    /** Avec ->withTrashed() sur la route : annonces supprimées incluses (301 / 410, jamais 404). */
    public function resolveSoftDeletableRouteBinding($value, $field = null)
    {
        return $this->resolveFromKey((string) $value, $this->newQuery()->withTrashed())->first();
    }

    /** @param  \Illuminate\Database\Eloquent\Builder<self>  $query */
    public function resolveFromKey(string $value, Builder $query): Builder
    {
        $prefix = Str::lower(config('immo.reference_prefix', 'IMM'));

        if (preg_match('/^(.*?)-?('.preg_quote($prefix, '/').'-\d+)$/i', $value, $m)) {
            return $query->where('reference', Str::upper($m[2]));
        }

        return $query->where('slug', $value);
    }

    /** URL publique canonique de l'annonce. */
    public function url(): string
    {
        return route('properties.show', $this);
    }

    /* -----------------------------------------------------------------
     |  Relations
     | -----------------------------------------------------------------
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /** Conversations client ↔ admin sur ce bien (« personnes intéressées »). */
    public function clientConversations(): HasMany
    {
        return $this->hasMany(Conversation::class)->where('type', \App\Enums\ConversationType::ClientAdmin);
    }

    /** Propriétaire de l'annonce (vendeur, ou admin pour les annonces de l'agence). Jamais affiché aux clients. */
    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Admin qui a validé l'annonce. */
    public function validator(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    /** Journal des changements de statut (du plus récent au plus ancien). */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(PropertyStatusLog::class)->latest('created_at')->latest('id');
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

    /**
     * Annonces visibles publiquement : publiées (validées par l'admin), dont le vendeur n'est pas suspendu.
     * À utiliser PARTOUT côté public (accueil, recherche, fiche, biens similaires, favoris…).
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', PropertyStatus::Publie)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('seller_profiles')
                ->whereColumn('seller_profiles.user_id', 'properties.user_id')
                ->whereNotNull('seller_profiles.suspended_at'));
    }

    /** Annonces d'un propriétaire. */
    #[Scope]
    protected function ownedBy(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id);
    }

    /** File de validation : annonces soumises ou annonces publiées avec des modifications en attente. */
    #[Scope]
    protected function awaitingModeration(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->where('status', PropertyStatus::EnAttente)->orWhereNotNull('pending_changes'));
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
     * Filtres de recherche (toutes clés optionnelles) :
     *  q, type, commune, quartier, rooms (1-4 exact, 5 = 5 et plus), min_price, max_price (loyer mensuel),
     *  max_entry_cost, furnished, available_now, individual_meter, parking, guard, features (tous requis),
     *  sort : recent | price_asc | price_desc | entry_cost | popular.
     * Sans clé "sort", aucun tri n'est appliqué (l'appelant gère son propre ordre).
     *
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '' && $value !== [] && $value !== false);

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
            ->when($filters['commune'] ?? null, fn (Builder $q, $commune) => $q->whereIn('commune', (array) $commune))
            ->when($filters['quartier'] ?? null, fn (Builder $q, $quartier) => $q->where('quartier', $quartier))
            ->when($filters['city'] ?? null, fn (Builder $q, $city) => $q->where('city', $city))
            // Loyer mensuel
            ->when($filters['min_price'] ?? null, fn (Builder $q, $min) => $q->where('price', '>=', (int) $min))
            ->when($filters['max_price'] ?? null, fn (Builder $q, $max) => $q->where('price', '<=', (int) $max))
            ->when($filters['offer'] ?? null, fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('offre_frais_reduits', true)->orWhere('offre_visite_reduite', true)))
            ->when($filters['max_entry_cost'] ?? null, fn (Builder $q, $max) => $q->whereNotNull('entry_cost')->where('entry_cost', '<=', (int) $max))
            // Pièces : 1 à 4 = nombre exact ; 5 = « 5 et plus »
            ->when($filters['rooms'] ?? null, fn (Builder $q, $rooms) => (int) $rooms >= 5
                ? $q->where('rooms', '>=', 5)
                : $q->where('rooms', (int) $rooms))
            ->when($filters['furnished'] ?? null, fn (Builder $q) => $q->where('furnished', true))
            ->when($filters['available_now'] ?? null, fn (Builder $q) => $q->where(fn (Builder $a) => $a->whereNull('available_from')->orWhere('available_from', '<=', today())))
            ->when($filters['individual_meter'] ?? null, fn (Builder $q) => $q->whereIn('electricity_meter', [ElectricityMeter::Individuel->value, ElectricityMeter::Prepaye->value]))
            ->when($filters['parking'] ?? null, fn (Builder $q) => $q->where('parking', true))
            ->when($filters['guard'] ?? null, fn (Builder $q) => $q->whereJsonContains('security', 'gardien'))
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
            'entry_cost' => $query->orderByRaw('entry_cost is null')->orderBy('entry_cost'),
            'popular' => $query->orderByDesc('views_count'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };
    }

    /* -----------------------------------------------------------------
     |  Location : loyer, coût d'entrée, disponibilité
     | -----------------------------------------------------------------
     */

    public function isShortStay(): bool
    {
        return $this->lease_duration === LeaseDuration::Courte || $this->type === PropertyType::ResidenceMeublee;
    }

    /**
     * Coût d'entrée = loyer × (mois de caution + mois d'avance) + frais d'agence.
     * Null en courte durée ou si aucune condition n'est renseignée.
     */
    public function computeEntryCost(): ?int
    {
        return \App\Services\CoutEntree::pour($this)['total'];
    }

    /**
     * Détail du coût d'entrée (affiché au clic). Ligne des frais d'agence avec « market » (montant habituel)
     * quand l'offre EnPix s'applique.
     *
     * @return list<array{label: string, amount: int, market?: int}>
     */
    public function entryCostBreakdown(): array
    {
        return \App\Services\CoutEntree::pour($this)['lines'];
    }

    /** Détail complet : total, économie, total habituel ailleurs (voir App\Services\CoutEntree). */
    public function entryCost(): array
    {
        return \App\Services\CoutEntree::pour($this);
    }

    /** Logement géré par EnPix avec au moins un avantage (badges, comparaison). */
    public function hasEnpixOffer(): bool
    {
        return (bool) ($this->offre_frais_reduits || $this->offre_visite_reduite);
    }

    /** Disponible dès aujourd'hui (pas de date, ou date passée). */
    public function isAvailableNow(): bool
    {
        return $this->available_from === null || $this->available_from->lte(today());
    }

    /** "Disponible immédiatement" / "Disponible le 15 janv." */
    public function availabilityLabel(): string
    {
        return $this->isAvailableNow()
            ? 'Disponible immédiatement'
            : 'Disponible le '.$this->available_from->translatedFormat($this->available_from->year === now()->year ? 'j M' : 'j M Y');
    }

    /** "3 pièces" / "Studio" — pour les titres et les cartes. */
    public function roomsLabel(): ?string
    {
        return $this->rooms && $this->type?->hasRoomVariants() ? $this->rooms.' pièce'.($this->rooms > 1 ? 's' : '') : null;
    }

    /** Montant formaté "150 000 FCFA" (espaces insécables). */
    public static function money(int|float|null $amount): string
    {
        return number_format((int) $amount, 0, ',', "\u{00A0}")."\u{00A0}".config('immo.currency', 'FCFA');
    }

    /** Limites de caution / avance / frais d'agence dépassées (config/location.php) : messages d'avertissement. */
    public function conditionWarnings(): array
    {
        $limits = config('location.limits');
        $warnings = [];

        if ($this->deposit_months > $limits['deposit_months_max']) {
            $warnings[] = 'Caution de '.$this->deposit_months.' mois : au-delà de la limite conseillée ('.$limits['deposit_months_max'].' mois).';
        }

        if ($this->advance_months > $limits['advance_months_max']) {
            $warnings[] = 'Avance de '.$this->advance_months.' mois : au-delà de la limite conseillée ('.$limits['advance_months_max'].' mois).';
        }

        if ($this->agency_fee_type === AgencyFeeType::Mois && $this->agency_fee > $limits['agency_fee_months_max']) {
            $warnings[] = 'Frais d\'agence de '.$this->agency_fee.' mois de loyer : au-delà de la limite conseillée ('.$limits['agency_fee_months_max'].' mois).';
        }

        return $warnings;
    }

    /* -----------------------------------------------------------------
     |  Accessors
     | -----------------------------------------------------------------
     */

    /** "150 000 FCFA / mois" ou "25 000 FCFA / nuit" — espaces insécables. */
    protected function formattedPrice(): Attribute
    {
        return Attribute::get(fn (): string => $this->isShortStay() && $this->nightly_price
            ? self::money($this->nightly_price)."\u{00A0}/ nuit"
            : self::money($this->price)."\u{00A0}/ mois");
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
     * Visible sur le site : uniquement une annonce publiée (validée) dont le vendeur n'est pas suspendu.
     * Même règle que le scope published().
     */
    public function isPubliclyVisible(): bool
    {
        return $this->isPublished() && ! $this->ownerIsSuspended();
    }

    public function ownerIsSuspended(): bool
    {
        if ($this->user_id === null) {
            return false;
        }

        return $this->relationLoaded('owner')
            ? (bool) $this->owner?->sellerProfile?->isSuspended()
            : SellerProfile::query()->where('user_id', $this->user_id)->whereNotNull('suspended_at')->exists();
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $this->user_id !== null && $this->user_id === $user->id;
    }

    /** Des modifications du vendeur attendent-elles la validation de l'admin ? */
    public function hasPendingChanges(): bool
    {
        return ! empty($this->pending_changes);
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

        // Médias ajoutés par un vendeur à une annonce DÉJÀ publiée : invisibles au public tant que
        // l'admin n'a pas approuvé les modifications (ils passent alors dans "images" / "videos").
        $this->addMediaCollection('pending_images')
            ->acceptsMimeTypes($imageMimes)
            ->acceptsFile(fn (File $file) => $file->size <= $imageMaxBytes);

        $this->addMediaCollection('pending_videos')
            ->acceptsMimeTypes(config('immo.media.video_mimes'))
            ->acceptsFile(fn (File $file) => $file->size <= $videoMaxBytes);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->performOnCollections('cover', 'images', 'pending_images')
            ->fit(Fit::Crop, 400, 300)
            ->format('webp')
            ->quality(80);

        $this->addMediaConversion('card')
            ->performOnCollections('cover', 'images', 'pending_images')
            ->fit(Fit::Crop, 800, 600)
            ->format('webp')
            ->quality(82);

        $this->addMediaConversion('large')
            ->performOnCollections('cover', 'images', 'pending_images')
            ->fit(Fit::Max, 1600, 1600)
            ->format('webp')
            ->quality(85);

        // Mini-image (≈ 300 octets) affichée floutée pendant le chargement des cartes
        $this->addMediaConversion('tiny')
            ->performOnCollections('cover', 'images', 'pending_images')
            ->fit(Fit::Crop, 24, 18)
            ->format('webp')
            ->quality(40);

        // Aperçu de partage (Open Graph : WhatsApp, Facebook…) : 1200×630 en JPEG, format le plus compatible
        $this->addMediaConversion('og')
            ->performOnCollections('cover', 'images', 'pending_images')
            ->fit(Fit::Crop, 1200, 630)
            ->format('jpg')
            ->quality(80);

        // Poster des vidéos. Par défaut, il est capturé par le navigateur de l'admin à l'envoi
        // (PropertyMediaService::storeVideoPoster). Si ffmpeg est installé sur le serveur (FFMPEG_PATH),
        // il est extrait de la vidéo pour celles qui n'en ont pas : sans ffmpeg, aucune tâche vouée à l'échec.
        if (self::ffmpegAvailable() && ! $media?->getCustomProperty('poster_from_browser')) {
            $this->addMediaConversion('poster')
                ->performOnCollections('videos', 'pending_videos')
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
