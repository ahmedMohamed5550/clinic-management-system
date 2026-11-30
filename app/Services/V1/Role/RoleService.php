<?php

namespace App\Services\V1\Role;

use App\Helpers\Helpers;
use App\Models\V1\Permission;
use App\Models\V1\Role;
use App\Models\V1\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

class RoleService
{
    /**
     * The role that must always retain full access (references/database.md,
     * Default Admin User Seeder; references/architecture.md, Role and
     * Permission Management Module — prevent accidental removal of the
     * Admin's full access).
     */
    public const ADMIN_ROLE_NAME = 'Admin';

    /**
     * Paginated, sorted role list (references/api-standards.md, List Operations).
     */
    public function index(Request $request)
    {
        [$sortBy, $perPage, $sortDirection] = $this->listParams($request, ['id', 'uuid', 'name', 'created_at']);

        return Role::query()
            ->orderBy($sortBy, $sortDirection)
            ->paginate($perPage);
    }

    /**
     * Resolve a role by its public uuid, with its permissions loaded.
     */
    public function show(string $uuid): Role
    {
        return Role::query()
            ->where('uuid', $uuid)
            ->with('permissions')
            ->firstOrFail();
    }

    /**
     * Create a role on the api guard inside a transaction and clear the
     * Spatie permission cache so the change takes effect immediately.
     */
    public function store(array $data): Role
    {
        return DB::transaction(function () use ($data): Role {
            $role = Role::query()->create([
                'name' => $data['name'],
                'guard_name' => config('auth.defaults.guard'),
            ]);

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $role->load('permissions');
        });
    }

    /**
     * Rename a role inside a transaction. The Admin role cannot be modified:
     * its name anchors the "Admin retains all permissions" guarantee of the
     * seeders and of this module's guards.
     */
    public function update(string $uuid, array $data): Role
    {
        return DB::transaction(function () use ($uuid, $data): Role {
            $role = Role::query()->where('uuid', $uuid)->firstOrFail();

            $this->assertNotAdmin($role, 'The Admin role cannot be modified.');

            $role->update(['name' => $data['name']]);

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $role->load('permissions');
        });
    }

    /**
     * Delete a single role by uuid. The Admin role is protected.
     */
    public function destroy(string $uuid): void
    {
        DB::transaction(function () use ($uuid): void {
            $role = Role::query()->where('uuid', $uuid)->firstOrFail();

            $this->assertNotAdmin($role, 'The Admin role cannot be deleted.');

            $role->delete();

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }

    /**
     * All-or-nothing bulk delete: verify every uuid resolves before deleting
     * anything (SKILL.md, Delete Operations). The Admin role is protected.
     */
    public function bulkDelete(array $uuids): int
    {
        $uniqueUuids = array_values(array_unique($uuids));

        $roles = Role::query()->whereIn('uuid', $uniqueUuids)->get();

        if ($roles->count() !== count($uniqueUuids)) {
            throw ValidationException::withMessages([
                'uuids' => 'One or more of the selected roles could not be found.',
            ]);
        }

        $roles->each(fn (Role $role) => $this->assertNotAdmin($role, 'The Admin role cannot be deleted.'));

        return DB::transaction(function () use ($roles): int {
            $count = 0;

            foreach ($roles as $role) {
                $role->delete();
                $count++;
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $count;
        });
    }

    /**
     * Paginated list of the available permissions.
     */
    public function permissions(Request $request)
    {
        [$sortBy, $perPage, $sortDirection] = $this->listParams($request, ['id', 'uuid', 'name']);

        return Permission::query()
            ->orderBy($sortBy, $sortDirection)
            ->paginate($perPage);
    }

    /**
     * Set the role's permissions to exactly the given set (Spatie
     * syncPermissions) inside a transaction, then clear the permission cache.
     */
    public function assignPermissions(string $uuid, array $permissionUuids): void
    {
        DB::transaction(function () use ($uuid, $permissionUuids): void {
            $role = Role::query()->where('uuid', $uuid)->firstOrFail();
            $permissions = $this->resolvePermissions($permissionUuids);

            $role->syncPermissions($permissions);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }

    /**
     * Revoke the given permissions from the role inside a transaction. The
     * Admin role must retain all available permissions (references/
     * architecture.md, Role and Permission Management Module).
     */
    public function removePermissions(string $uuid, array $permissionUuids): void
    {
        DB::transaction(function () use ($uuid, $permissionUuids): void {
            $role = Role::query()->where('uuid', $uuid)->firstOrFail();

            if ($role->name === self::ADMIN_ROLE_NAME) {
                throw ValidationException::withMessages([
                    'role' => 'The Admin role must retain all available permissions.',
                ]);
            }

            $permissions = $this->resolvePermissions($permissionUuids);

            foreach ($permissions as $permission) {
                $role->revokePermissionTo($permission);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }

    /**
     * Assign the role to the given users inside a transaction. Spatie's
     * Role/User models expose no syncWithoutDetaching — assign each user
     * individually.
     */
    public function assignToUsers(string $uuid, array $userUuids): void
    {
        DB::transaction(function () use ($uuid, $userUuids): void {
            $role = Role::query()->where('uuid', $uuid)->firstOrFail();
            $users = $this->resolveUsers($userUuids);

            foreach ($users as $user) {
                $user->assignRole($role);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }

    /**
     * Remove the role from the given users inside a transaction.
     */
    public function removeFromUsers(string $uuid, array $userUuids): void
    {
        DB::transaction(function () use ($uuid, $userUuids): void {
            $role = Role::query()->where('uuid', $uuid)->firstOrFail();
            $users = $this->resolveUsers($userUuids);

            foreach ($users as $user) {
                $user->removeRole($role);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }

    // ------------------------------------------------------------------
    // Internal helpers
    // ------------------------------------------------------------------

    /**
     * Normalize the approved list parameters (references/api-standards.md,
     * List Operations): whitelist the sort column, restrict the direction to
     * asc|desc, and fall back to the approved defaults on invalid input.
     *
     * @return array{0: string, 1: int, 2: string} [sortBy, perPage, sortDirection]
     */
    protected function listParams(Request $request, array $allowedSortColumns): array
    {
        $params = Helpers::getBasicRequestParams($request);

        $sortBy = in_array($params['sortBy'], $allowedSortColumns, true) ? $params['sortBy'] : 'id';
        $sortDirection = strtolower((string) $params['sortDirection']) === 'asc' ? 'asc' : 'desc';

        $perPage = (int) $params['per_page'];
        if ($perPage <= 0) {
            $perPage = Helpers::getPagination();
        }

        return [$sortBy, $perPage, $sortDirection];
    }

    /**
     * Resolve permission uuids to the V1 Permission models, all-or-nothing.
     *
     * @return Collection<int, Permission>
     */
    protected function resolvePermissions(array $permissionUuids): Collection
    {
        $uniqueUuids = array_values(array_unique($permissionUuids));

        $permissions = Permission::query()->whereIn('uuid', $uniqueUuids)->get();

        if ($permissions->count() !== count($uniqueUuids)) {
            throw ValidationException::withMessages([
                'permission_uuids' => 'One or more of the selected permissions could not be found.',
            ]);
        }

        return $permissions;
    }

    /**
     * Resolve user uuids to the V1 User models, all-or-nothing.
     *
     * @return Collection<int, User>
     */
    protected function resolveUsers(array $userUuids): Collection
    {
        $uniqueUuids = array_values(array_unique($userUuids));

        $users = User::query()->whereIn('uuid', $uniqueUuids)->get();

        if ($users->count() !== count($uniqueUuids)) {
            throw ValidationException::withMessages([
                'user_uuids' => 'One or more of the selected users could not be found.',
            ]);
        }

        return $users;
    }

    protected function assertNotAdmin(Role $role, string $message): void
    {
        if ($role->name === self::ADMIN_ROLE_NAME) {
            throw ValidationException::withMessages([
                'role' => $message,
            ]);
        }
    }
}
