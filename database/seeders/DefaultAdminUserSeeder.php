<?php

namespace Database\Seeders;

use App\Models\V1\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds the default administrator who holds the Admin role and can therefore
 * manage every module, every role, and every permission from day one.
 *
 * firstOrCreate keeps re-runs idempotent and goes through the Eloquent model
 * so the UUID hook fires on create.
 */
class DefaultAdminUserSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'admin@example.local';

    public const ADMIN_PASSWORD = 'Admin@1234';

    public function run(): void
    {
        $admin = User::query()->firstOrCreate(
            ['email' => self::ADMIN_EMAIL],
            [
                'name' => 'Default Admin',
                'password' => Hash::make(self::ADMIN_PASSWORD),
                'email_verified_at' => now(),
            ]
        );

        if (! $admin->hasRole(RolesAndPermissionsSeeder::ADMIN_ROLE_NAME)) {
            $admin->assignRole(RolesAndPermissionsSeeder::ADMIN_ROLE_NAME);
        }
    }
}
