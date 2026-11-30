<?php

namespace Database\Seeders;

use App\Models\V1\Permission;
use App\Models\V1\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds every module permission and the Admin role that holds all of them.
 *
 * The permission names are aggregated from the module Wire-up Manifests
 * (clinics, doctors, appointments) plus the Role and Permission Management
 * module itself — never invented here. firstOrCreate + syncPermissions make
 * re-runs idempotent, and the Spatie permission cache is cleared so the new
 * permissions take effect immediately.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * The Admin role created and protected by the Role and Permission
     * Management module.
     */
    public const ADMIN_ROLE_NAME = 'Admin';

    /**
     * Every permission of the project, grouped by module.
     *
     * @return array<string, list<string>>
     */
    public static function permissions(): array
    {
        return [
            'Clinics' => [
                'clinics-list',
                'clinics-show',
                'clinics-create',
                'clinics-update',
                'clinics-delete',
                'clinics-bulk-delete',
            ],
            'Doctors' => [
                'doctors-list',
                'doctors-show',
                'doctors-create',
                'doctors-update',
                'doctors-delete',
                'doctors-bulk-delete',
            ],
            'Appointments' => [
                'appointments-list',
                'appointments-show',
                'appointments-create',
                'appointments-update',
                'appointments-delete',
                'appointments-bulk-delete',
            ],
            'Roles and Permissions' => [
                'roles-list',
                'roles-show',
                'roles-create',
                'roles-update',
                'roles-delete',
                'roles-bulk-delete',
                'permissions-list',
                'roles-assign-permissions',
                'roles-remove-permissions',
                'roles-assign-users',
                'roles-remove-users',
            ],
        ];
    }

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = config('auth.defaults.guard');

        $permissionNames = collect(self::permissions())->flatten()->values();

        foreach ($permissionNames as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => $guard]);
        }

        $admin = Role::query()->firstOrCreate([
            'name' => self::ADMIN_ROLE_NAME,
            'guard_name' => $guard,
        ]);
        $admin->syncPermissions($permissionNames->all());
    }
}
