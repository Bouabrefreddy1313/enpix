<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TransactionType: string
{
    use HasOptions;

    case Location = 'location';
    case Vente = 'vente';

    public function label(): string
    {
        return match ($this) {
            self::Location => 'À louer',
            self::Vente => 'À vendre',
        };
    }
}
