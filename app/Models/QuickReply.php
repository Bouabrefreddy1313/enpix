<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class QuickReply extends Model
{
    /** @var list<string> */
    protected $fillable = ['body', 'position', 'created_by'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
