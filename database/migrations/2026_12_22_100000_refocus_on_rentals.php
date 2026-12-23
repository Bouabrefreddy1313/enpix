<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Recentrage sur la LOCATION de logements (sûre en production, aucune donnée perdue).
 *
 *  1. Nouvelles colonnes propres à la location (coût d'entrée, compteurs, disponibilité…).
 *  2. Données :
 *     - annonces en vente, terrains, bureaux, magasins, statut "vendu" → statut "archive"
 *       (valeurs d'origine conservées dans flags.legacy) ;
 *     - "maison" → "maison_basse" ; période "jour" → prix par nuit ; période "an" → loyer / 12 ;
 *     - parking et gardien quittent la liste d'équipements pour devenir des champs ;
 *     - commune "Riviera" → Cocody (quartier conservé) ;
 *     - rapport : storage/logs/location-migration.log (et commande location:archive-report).
 *  3. Suppression des colonnes transaction et price_period (après l'archivage).
 */
return new class extends Migration
{
    private const LEGACY_TYPES = ['terrain', 'bureau', 'magasin'];

    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->string('type', 30)->change();
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->unsignedTinyInteger('rooms')->nullable()->after('type');               // pièces
            $table->unsignedBigInteger('nightly_price')->nullable()->after('price');      // résidence meublée
            $table->unsignedTinyInteger('deposit_months')->nullable()->after('nightly_price'); // caution
            $table->unsignedTinyInteger('advance_months')->nullable()->after('deposit_months'); // avance
            $table->string('agency_fee_type', 10)->nullable()->after('advance_months');   // montant | mois
            $table->unsignedBigInteger('agency_fee')->nullable()->after('agency_fee_type');
            $table->unsignedBigInteger('entry_cost')->nullable()->after('agency_fee');    // calculé
            $table->string('lease_duration', 15)->default('longue_duree')->after('entry_cost');
            $table->date('available_from')->nullable()->after('lease_duration');         // null = immédiatement
            $table->boolean('internal_toilets')->nullable()->after('bathrooms');
            $table->string('kitchen', 10)->nullable()->after('internal_toilets');
            $table->string('electricity_meter', 12)->nullable()->after('kitchen');
            $table->string('water_meter', 12)->nullable()->after('electricity_meter');
            $table->json('security')->nullable()->after('water_meter');                  // gardien, clôture, portail
            $table->boolean('parking')->default(false)->after('security');
            $table->tinyInteger('floor')->nullable()->after('parking');                  // 0 = rez-de-chaussée
            $table->boolean('car_access')->nullable()->after('floor');                   // rue bitumée / praticable
            $table->timestamp('rented_at')->nullable()->after('published_at');           // passage en "loué"
        });

        $this->migrateData();

        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex('properties_matching_index');
            $table->dropIndex('properties_transaction_type_index');
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn(['transaction', 'price_period']);
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->index(['commune', 'type', 'rooms'], 'properties_matching_index');
            $table->index('entry_cost');
            $table->index('available_from');
            $table->index(['status', 'rented_at']);
        });
    }

    private function migrateData(): void
    {
        $report = [];
        $aliases = config('location.commune_aliases', ['Riviera' => 'Cocody']);

        DB::table('properties')->orderBy('id')->chunkById(200, function ($rows) use (&$report, $aliases) {
            foreach ($rows as $row) {
                $flags = json_decode($row->flags ?? 'null', true) ?: [];
                $features = json_decode($row->features ?? '[]', true) ?: [];
                $update = [];
                $legacy = [];

                // Ventes, anciens types, "vendu" → archivées
                $archive = $row->transaction === 'vente' || in_array($row->type, self::LEGACY_TYPES, true) || $row->status === 'vendu';

                if ($archive) {
                    $legacy = ['transaction' => $row->transaction, 'type' => $row->type, 'status' => $row->status, 'price_period' => $row->price_period, 'price' => $row->price];
                    $update['status'] = 'archive';
                    $update['is_featured'] = false;
                    $report[] = sprintf('ARCHIVÉE  #%d %s | %s | %s | %s | %s FCFA | statut d\'origine : %s',
                        $row->id, $row->reference, $row->title, $row->type, $row->transaction, number_format((int) $row->price, 0, ',', ' '), $row->status);
                }

                if ($row->type === 'maison') {
                    $update['type'] = 'maison_basse';
                }

                // Période de prix → modèle "location"
                if ($row->price_period === 'jour' && ! $archive) {
                    $update['nightly_price'] = $row->price;
                    $update['lease_duration'] = 'courte_duree';
                    $legacy['price_period'] = 'jour';
                    $report[] = sprintf('PRIX/NUIT #%d %s : %s FCFA par nuit (courte durée)', $row->id, $row->reference, number_format((int) $row->price, 0, ',', ' '));
                } elseif ($row->price_period === 'an' && ! $archive) {
                    $update['price'] = (int) round($row->price / 12);
                    $legacy['price_period'] = 'an';
                    $legacy['price'] = $row->price;
                    $report[] = sprintf('ANNUEL    #%d %s : %s FCFA/an → %s FCFA/mois', $row->id, $row->reference, number_format((int) $row->price, 0, ',', ' '), number_format($update['price'], 0, ',', ' '));
                }

                // Parking et gardien deviennent des champs à part entière
                if (in_array('parking', $features, true)) {
                    $update['parking'] = true;
                }

                if (in_array('gardien', $features, true)) {
                    $update['security'] = json_encode(['gardien']);
                }

                $remaining = array_values(array_diff($features, ['parking', 'gardien']));
                if ($remaining !== $features) {
                    $update['features'] = json_encode($remaining);
                }

                // Pièces : chambres + salon(s) ; studio = 1
                $type = $update['type'] ?? $row->type;
                $update['rooms'] = match (true) {
                    $type === 'studio' => 1,
                    $row->bedrooms > 0 => min(20, $row->bedrooms + max(1, (int) $row->living_rooms)),
                    default => null,
                };

                if ($row->status === 'loue') {
                    $update['rented_at'] = $row->updated_at;
                }

                if (isset($aliases[$row->commune])) {
                    $legacy['commune'] = $row->commune;
                    $update['commune'] = $aliases[$row->commune];
                }

                if ($legacy !== []) {
                    $flags['legacy'] = $legacy + ['migrated_at' => now()->toDateTimeString()];
                    $update['flags'] = json_encode($flags);
                }

                DB::table('properties')->where('id', $row->id)->update($update);
            }
        });

        // Anciennes "communes" devenues des quartiers : profils vendeurs et zones d'alerte
        foreach ($aliases as $from => $to) {
            DB::table('seller_profiles')->where('commune', $from)->update(['commune' => $to]);
        }

        DB::table('users')->whereNotNull('notification_preferences')->orderBy('id')->chunkById(500, function ($users) use ($aliases) {
            foreach ($users as $user) {
                $prefs = json_decode($user->notification_preferences, true) ?: [];
                $communes = array_values(array_unique(array_map(fn ($c) => $aliases[$c] ?? $c, $prefs['communes'] ?? [])));

                if (($prefs['communes'] ?? []) !== $communes) {
                    $prefs['communes'] = $communes;
                    if (($prefs['transaction'] ?? null) === 'vente') {
                        $prefs['transaction'] = null;
                    }
                    DB::table('users')->where('id', $user->id)->update(['notification_preferences' => json_encode($prefs)]);
                }
            }
        });

        $this->writeReport($report);
    }

    private function writeReport(array $lines): void
    {
        $content = '['.now()->toDateTimeString().'] Recentrage sur la location — '.count(array_filter($lines, fn ($l) => str_starts_with($l, 'ARCHIVÉE'))).' annonce(s) archivée(s)'.PHP_EOL
            .implode(PHP_EOL, $lines).PHP_EOL.PHP_EOL;

        rescue(fn () => File::append(storage_path('logs/location-migration.log'), $content), report: false);
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex('properties_matching_index');
            $table->dropIndex(['entry_cost']);
            $table->dropIndex(['available_from']);
            $table->dropIndex(['status', 'rented_at']);
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->string('transaction', 10)->default('location')->after('type');
            $table->string('price_period', 5)->nullable()->after('price');
        });

        // Restauration des valeurs d'origine conservées dans flags.legacy
        DB::table('properties')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $legacy = (json_decode($row->flags ?? 'null', true) ?: [])['legacy'] ?? [];
                DB::table('properties')->where('id', $row->id)->update(array_filter([
                    'transaction' => $legacy['transaction'] ?? 'location',
                    'price_period' => $legacy['price_period'] ?? 'mois',
                    'type' => $legacy['type'] ?? ($row->type === 'maison_basse' ? 'maison' : null),
                    'status' => $legacy['status'] ?? null,
                    'price' => $legacy['price'] ?? null,
                    'commune' => $legacy['commune'] ?? null,
                ], fn ($v) => $v !== null));
            }
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn([
                'rooms', 'nightly_price', 'deposit_months', 'advance_months', 'agency_fee_type', 'agency_fee', 'entry_cost',
                'lease_duration', 'available_from', 'internal_toilets', 'kitchen', 'electricity_meter', 'water_meter',
                'security', 'parking', 'floor', 'car_access', 'rented_at',
            ]);
            $table->index(['commune', 'type', 'transaction'], 'properties_matching_index');
            $table->index(['transaction', 'type']);
        });
    }
};
