<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@immo.ci'],
            [
                'name' => 'Administrateur EnPix',
                'phone' => '+2250700000000',
                'password' => 'password', // haché automatiquement (cast "hashed")
                'email_verified_at' => now(),
            ],
        );

        $admin->syncRoles([User::ROLE_ADMIN]);

        if (app()->isProduction()) {
            $this->command?->warn('⚠️  Compte admin@immo.ci créé avec le mot de passe "password" : changez-le immédiatement.');
        }
    }
}
