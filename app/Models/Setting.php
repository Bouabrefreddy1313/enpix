<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Paramètre du site (clé → valeur JSON). Lu via App\Support\Settings (avec cache). */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
