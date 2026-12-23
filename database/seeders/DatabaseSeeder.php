<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            AdminSeeder::class,
            QuickReplySeeder::class,
            PropertySeeder::class,
            GuideSeeder::class, // 6 brouillons, jamais publiés automatiquement
        ]);

        // Clients, conversations, favoris et visites fictifs : jamais en production.
        if (! app()->isProduction()) {
            $this->call([DemoActivitySeeder::class, DemoSellerSeeder::class]);
        }
    }
}
