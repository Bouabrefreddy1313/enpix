<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Rôles de l'application (idempotent : peut être relancé en production sans risque).
 *   php artisan db:seed --class=RoleSeeder --force
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findOrCreate(User::ROLE_ADMIN, 'web');
        Role::findOrCreate(User::ROLE_CLIENT, 'web');
        Role::findOrCreate(User::ROLE_SELLER, 'web');
    }
}
