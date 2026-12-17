<?php

namespace Database\Seeders;

use App\Enums\PropertyStatus;
use App\Models\Property;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Comptes de démonstration pour tester le circuit vendeur (jamais en production) — idempotent.
 *   vendeur@immo.ci / password   (vendeur, agence non vérifiée, 1 annonce en attente)
 *   client@immo.ci  / password   (client)
 */
class DemoSellerSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $seller = User::query()->firstOrCreate(
            ['email' => 'vendeur@immo.ci'],
            ['name' => 'Koffi Yao', 'phone' => '+2250511223344', 'password' => 'password', 'email_verified_at' => now()],
        );
        $seller->syncRoles([User::ROLE_SELLER]);

        SellerProfile::query()->firstOrCreate(['user_id' => $seller->id], [
            'type' => 'agence',
            'agency_name' => 'Agence Les Palmiers',
            'commune' => 'Cocody',
            'whatsapp' => '+2250511223344',
        ]);

        if (! Property::query()->where('user_id', $seller->id)->exists()) {
            Property::factory()->create([
                'user_id' => $seller->id,
                'title' => 'Appartement 3 pièces à Angré (démo vendeur)',
                'commune' => 'Cocody',
                'status' => PropertyStatus::EnAttente,
                'published_at' => null,
                'submitted_at' => now()->subHours(3),
            ]);
        }

        $client = User::query()->firstOrCreate(
            ['email' => 'client@immo.ci'],
            ['name' => 'Aya Kouamé', 'password' => 'password', 'email_verified_at' => now()],
        );

        if (! $client->roles()->exists()) {
            $client->assignRole(User::ROLE_CLIENT);
        }

        $this->command?->info('Démo : vendeur@immo.ci / client@immo.ci (mot de passe : password).');
    }
}
