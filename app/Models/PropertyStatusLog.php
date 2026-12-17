<?php

namespace App\Models;

use App\Enums\PropertyStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Journal des changements de statut d'une annonce (timeline).
 */
class PropertyStatusLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'property_id',
        'from_status',
        'to_status',
        'user_id',
        'comment',
    ];

    protected function casts(): array
    {
        return [
            'from_status' => PropertyStatus::class,
            'to_status' => PropertyStatus::class,
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
