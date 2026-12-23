<?php

namespace App\Services;

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * « Vus récemment » : 20 dernières annonces consultées. En base pour un compte connecté
 * (table recently_viewed), en localStorage pour un invité (resources/js/recent.js), fusionnées à la connexion.
 */
class RecentlyViewed
{
    public const LIMIT = 20;

    public function record(User $user, Property $property): void
    {
        DB::table('recently_viewed')->upsert(
            [['user_id' => $user->id, 'property_id' => $property->id, 'viewed_at' => now()]],
            ['user_id', 'property_id'],
            ['viewed_at'],
        );

        $this->trim($user);
    }

    /** Fusionne l'historique local (invité qui vient de se connecter). @param list<int> $ids du plus récent au plus ancien */
    public function merge(User $user, array $ids): void
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, self::LIMIT);
        $valid = Property::query()->whereKey($ids)->pluck('id')->all();
        $existing = DB::table('recently_viewed')->where('user_id', $user->id)->pluck('property_id')->all();

        $rows = [];
        foreach ($ids as $rank => $id) {
            if (in_array($id, $valid, true) && ! in_array($id, $existing, true)) {
                $rows[] = ['user_id' => $user->id, 'property_id' => $id, 'viewed_at' => now()->subSeconds($rank + 1)];
            }
        }

        if ($rows) {
            DB::table('recently_viewed')->insertOrIgnore($rows);
            $this->trim($user);
        }
    }

    /** Annonces encore en ligne, du plus récent au plus ancien. @param list<int>|null $ids historique local (invité) */
    public function properties(?User $user, ?array $ids = null, int $limit = 12): Collection
    {
        if ($user) {
            $ids = DB::table('recently_viewed')->where('user_id', $user->id)->orderByDesc('viewed_at')->limit(self::LIMIT)->pluck('property_id')->all();
        }

        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array) $ids)))), 0, self::LIMIT);

        if ($ids === []) {
            return collect();
        }

        return Property::query()->published()->forCards()->whereKey($ids)->get()
            ->sortBy(fn (Property $p) => array_search($p->id, $ids, true))->take($limit)->values();
    }

    private function trim(User $user): void
    {
        $keep = DB::table('recently_viewed')->where('user_id', $user->id)->orderByDesc('viewed_at')->limit(self::LIMIT)->pluck('id');
        DB::table('recently_viewed')->where('user_id', $user->id)->whereNotIn('id', $keep)->delete();
    }
}
