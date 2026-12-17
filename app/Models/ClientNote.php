<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Note interne de l'agence sur un client — réservée aux admins.
 */
class ClientNote extends Model
{
    /** @var list<string> */
    protected $fillable = ['user_id', 'body', 'updated_by'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
