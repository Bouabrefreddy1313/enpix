<?php

namespace App\Models;

use App\Enums\DeviceType;
use App\Enums\TrafficSource;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class PageVisit extends Model
{
    /** @use HasFactory<\Database\Factories\PageVisitFactory> */
    use HasFactory, MassPrunable;

    /** Durée de conservation des statistiques (mois). */
    public const RETENTION_MONTHS = 12;

    /** Table d'événements : pas de colonne updated_at. */
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'visitor_id',
        'user_id',
        'property_id',
        'url',
        'route_name',
        'referrer',
        'source',
        'device',
        'browser',
        'os',
        'ip_hash',
        'is_pwa',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'source' => TrafficSource::class,
            'device' => DeviceType::class,
            'is_pwa' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /** Visites de plus de 12 mois : supprimées par la tâche planifiée "model:prune" (routes/console.php). */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }

    /** Hash non réversible de l'IP (salé avec APP_KEY) : aucune IP en clair n'est stockée. */
    public static function hashIp(?string $ip): ?string
    {
        return $ip ? hash('sha256', $ip.'|'.config('app.key')) : null;
    }

    /* ---------------------------- Relations ---------------------------- */

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    /* ------------------------------ Scopes ----------------------------- */

    #[Scope]
    protected function between(Builder $query, Carbon $from, Carbon $to): void
    {
        $query->whereBetween('created_at', [$from, $to]);
    }

    #[Scope]
    protected function lastDays(Builder $query, int $days): void
    {
        $query->where('created_at', '>=', now()->subDays($days)->startOfDay());
    }

    #[Scope]
    protected function forProperty(Builder $query, Property|int $property): void
    {
        $query->where('property_id', $property instanceof Property ? $property->id : $property);
    }
}
