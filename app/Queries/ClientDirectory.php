<?php

namespace App\Queries;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Liste des clients (page /admin/clients et export CSV) : recherche + tri + compteurs.
 */
final class ClientDirectory
{
    /** @param  'recent'|'activity'|'conversations'|'name'  $sort */
    public static function query(string $search = '', string $sort = 'recent'): Builder
    {
        $term = trim($search);
        $digits = preg_replace('/\D/', '', $term);

        $query = User::role(User::ROLE_CLIENT)
            ->withCount(['conversations', 'sentMessages', 'favorites'])
            ->withMax('conversations', 'last_message_at')
            ->when($term !== '', function (Builder $q) use ($term, $digits) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';
                $q->where(function (Builder $q) use ($like, $digits) {
                    $q->where('name', 'like', $like)->orWhere('email', 'like', $like);
                    if (strlen($digits) >= 4) {
                        $q->orWhereRaw("replace(phone, ' ', '') like ?", ['%'.$digits.'%']);
                    }
                });
            });

        return match ($sort) {
            'activity' => $query->orderByRaw('last_seen_at is null')->orderByDesc('last_seen_at'),
            'conversations' => $query->orderByDesc('conversations_count')->orderByDesc('users.id'),
            'name' => $query->orderBy('name'),
            default => $query->orderByDesc('users.created_at')->orderByDesc('users.id'),
        };
    }

}
