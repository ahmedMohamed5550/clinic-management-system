<?php

namespace Tests\Feature\V1;

use App\Models\V1\Permission;
use App\Models\V1\Role;
use App\Models\V1\User;
use Laravel\Passport\Client;
use Tests\TestCase;

/**
 * Feature spec for the Role and Permission Management module.
 *
 * Every authenticated request runs the real authorization code + PKCE login
 * flow (references/testing.md §9): POST /api/v1/auth/login with the seeded
 * First Party PKCE Client, then POST /oauth/token — never User::createToken().
 * The Admin role and every module permission come from DatabaseSeeder
 * (RefreshDatabase + public $seed = true on the base TestCase).
 */
class RoleTest extends TestCase
{
    protected User $adminUser;

    protected string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();

        // The approved UserFactory hashes 'password' as the default password.
        $this->adminUser = User::factory()->create();
        $this->adminUser->assignRole('Admin');
        $this->adminToken = $this->tokenFor($this->adminUser);
    }

    // ------------------------------------------------------------------
    // PKCE login helpers (references/testing.md §9 — real Passport flow)
    // ------------------------------------------------------------------

    protected function codeVerifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    }

    protected function codeChallenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    protected function firstPartyClientId(): string
    {
        return Client::where('name', 'First Party PKCE Client')
            ->where('revoked', false)
            ->sole()
            ->id;
    }

    /**
     * Run the complete login + exchange flow for a user and return the
     * access token.
     */
    protected function tokenFor(User $user): string
    {
        $verifier = $this->codeVerifier();
        $clientId = $this->firstPartyClientId();

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
            'client_id' => $clientId,
            'redirect_uri' => config('app.url'),
            'code_challenge' => $this->codeChallenge($verifier),
            'code_challenge_method' => 'S256',
        ]);
        $login->assertOk();

        $exchange = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => config('app.url'),
            'code' => $login->json('data.code'),
            'code_verifier' => $verifier,
        ]);
        $exchange->assertOk();

        return (string) $exchange->json('access_token');
    }

    /**
     * Assert the approved response envelope and HTTP status.
     */
    protected function assertEnvelope($response, int $status): void
    {
        $response->assertStatus($status);
        $response->assertJsonStructure(['message', 'status_code', 'data']);
        $response->assertJsonPath('status_code', $status);
    }

    protected function adminHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->adminToken];
    }

    // ------------------------------------------------------------------
    // Authentication and authorization gates
    // ------------------------------------------------------------------

    public function test_roles_list_requires_authentication(): void
    {
        $response = $this->getJson('/api/v1/roles');

        $this->assertEnvelope($response, 401);
    }

    public function test_roles_list_requires_permission(): void
    {
        $user = User::factory()->create(); // no role, no permissions

        $response = $this->getJson('/api/v1/roles', [
            'Authorization' => 'Bearer '.$this->tokenFor($user),
        ]);

        $this->assertEnvelope($response, 403);
    }

    // ------------------------------------------------------------------
    // Role CRUD
    // ------------------------------------------------------------------

    public function test_admin_can_list_roles(): void
    {
        $response = $this->getJson('/api/v1/roles', $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $response->assertJsonPath('message', 'Roles retrieved successfully.');
        $response->assertJsonStructure([
            'data' => ['data', 'links', 'meta'],
        ]);
    }

    public function test_roles_list_supports_pagination_and_sorting(): void
    {
        Role::query()->create(['name' => 'Beta', 'guard_name' => 'api']);
        Role::query()->create(['name' => 'Alpha', 'guard_name' => 'api']);

        $response = $this->getJson('/api/v1/roles?sortBy=name&sortDirection=asc&per_page=5', $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $response->assertJsonPath('data.data.0.name', 'Admin');
        $response->assertJsonPath('data.data.1.name', 'Alpha');
        $response->assertJsonPath('data.data.2.name', 'Beta');
    }

    public function test_admin_can_create_role(): void
    {
        $response = $this->postJson('/api/v1/roles', ['name' => 'Doctor'], $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $response->assertJsonPath('message', 'Roles created successfully.');

        $uuid = $response->json('data.uuid');
        $this->assertNotNull($uuid);
        $this->assertDatabaseHas('roles', ['uuid' => $uuid, 'name' => 'Doctor']);
    }

    public function test_create_role_validates_unique_name(): void
    {
        Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);

        $response = $this->postJson('/api/v1/roles', ['name' => 'Doctor'], $this->adminHeaders());

        $this->assertEnvelope($response, 422);
        $this->assertDatabaseCount('roles', 2); // seeded Admin + the pre-created Doctor
    }

    public function test_create_role_requires_name(): void
    {
        $response = $this->postJson('/api/v1/roles', [], $this->adminHeaders());

        $this->assertEnvelope($response, 422);
    }

    public function test_mass_assignment_fields_are_ignored(): void
    {
        $response = $this->postJson('/api/v1/roles', [
            'name' => 'Doctor',
            'uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'id' => 999,
        ], $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $this->assertNotSame('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $response->json('data.uuid'));
        $this->assertDatabaseHas('roles', ['name' => 'Doctor', 'uuid' => $response->json('data.uuid')]);
    }

    public function test_admin_can_show_role_with_permissions(): void
    {
        $role = Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);
        $role->givePermissionTo(Permission::query()->firstOrFail());

        $response = $this->getJson('/api/v1/roles/'.$role->uuid, $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $response->assertJsonPath('message', 'Roles retrieved successfully.');
        $response->assertJsonPath('data.uuid', $role->uuid);
        $response->assertJsonPath('data.name', 'Doctor');
        $response->assertJsonCount(1, 'data.permissions');
    }

    public function test_show_returns_404_for_unknown_uuid(): void
    {
        $response = $this->getJson('/api/v1/roles/00000000-0000-0000-0000-000000000000', $this->adminHeaders());

        $this->assertEnvelope($response, 404);
    }

    public function test_admin_can_update_role(): void
    {
        $role = Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);

        $response = $this->putJson('/api/v1/roles/'.$role->uuid, ['name' => 'Head Doctor'], $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $response->assertJsonPath('message', 'Roles updated successfully.');
        $this->assertDatabaseHas('roles', ['uuid' => $role->uuid, 'name' => 'Head Doctor']);
    }

    public function test_update_role_validates_unique_name(): void
    {
        Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);
        $role = Role::query()->create(['name' => 'Nurse', 'guard_name' => 'api']);

        $response = $this->putJson('/api/v1/roles/'.$role->uuid, ['name' => 'Doctor'], $this->adminHeaders());

        $this->assertEnvelope($response, 422);
        $this->assertDatabaseHas('roles', ['uuid' => $role->uuid, 'name' => 'Nurse']);
    }

    public function test_admin_role_cannot_be_updated(): void
    {
        $admin = Role::query()->where('name', 'Admin')->firstOrFail();

        $response = $this->putJson('/api/v1/roles/'.$admin->uuid, ['name' => 'Renamed'], $this->adminHeaders());

        $this->assertEnvelope($response, 422);
        $this->assertDatabaseHas('roles', ['uuid' => $admin->uuid, 'name' => 'Admin']);
    }

    public function test_admin_can_delete_role(): void
    {
        $role = Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);

        $response = $this->deleteJson('/api/v1/roles/'.$role->uuid, [], $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $response->assertJsonPath('message', 'Roles deleted successfully.');
        $this->assertDatabaseMissing('roles', ['uuid' => $role->uuid]);
    }

    public function test_delete_returns_404_for_unknown_uuid(): void
    {
        $response = $this->deleteJson('/api/v1/roles/00000000-0000-0000-0000-000000000000', [], $this->adminHeaders());

        $this->assertEnvelope($response, 404);
    }

    public function test_admin_role_cannot_be_deleted(): void
    {
        $admin = Role::query()->where('name', 'Admin')->firstOrFail();

        $response = $this->deleteJson('/api/v1/roles/'.$admin->uuid, [], $this->adminHeaders());

        $this->assertEnvelope($response, 422);
        $this->assertDatabaseHas('roles', ['uuid' => $admin->uuid]);
    }

    public function test_admin_can_bulk_delete_roles(): void
    {
        $roleA = Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);
        $roleB = Role::query()->create(['name' => 'Nurse', 'guard_name' => 'api']);

        $response = $this->deleteJson('/api/v1/roles/bulk-delete', ['uuids' => [$roleA->uuid, $roleB->uuid]], $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $response->assertJsonPath('message', 'Roles deleted successfully.');
        $this->assertDatabaseMissing('roles', ['uuid' => $roleA->uuid]);
        $this->assertDatabaseMissing('roles', ['uuid' => $roleB->uuid]);
    }

    public function test_bulk_delete_is_all_or_nothing(): void
    {
        $role = Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);

        $response = $this->deleteJson('/api/v1/roles/bulk-delete', ['uuids' => [$role->uuid, '00000000-0000-0000-0000-000000000000']], $this->adminHeaders());

        $this->assertEnvelope($response, 422);
        $this->assertDatabaseHas('roles', ['uuid' => $role->uuid]); // nothing was deleted
    }

    public function test_bulk_delete_rejects_the_admin_role(): void
    {
        $admin = Role::query()->where('name', 'Admin')->firstOrFail();
        $role = Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);

        $response = $this->deleteJson('/api/v1/roles/bulk-delete', ['uuids' => [$role->uuid, $admin->uuid]], $this->adminHeaders());

        $this->assertEnvelope($response, 422);
        $this->assertDatabaseHas('roles', ['uuid' => $role->uuid]); // nothing was deleted
        $this->assertDatabaseHas('roles', ['uuid' => $admin->uuid]);
    }

    // ------------------------------------------------------------------
    // Permissions listing and role-permission management
    // ------------------------------------------------------------------

    public function test_admin_can_list_available_permissions(): void
    {
        $response = $this->getJson('/api/v1/roles/permissions?sortDirection=asc&per_page=100', $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $response->assertJsonPath('message', 'Permissions retrieved successfully.');
        $response->assertJsonStructure([
            'data' => ['data', 'links', 'meta'],
        ]);

        $names = collect($response->json('data.data'))->pluck('name')->all();
        $this->assertContains('roles-list', $names);
        $this->assertContains('roles-create', $names);
    }

    public function test_admin_can_assign_permissions_to_a_role(): void
    {
        $role = Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);
        $permissions = Permission::query()->whereIn('name', ['clinics-list', 'clinics-show'])->get();
        $this->assertCount(2, $permissions);

        $response = $this->postJson('/api/v1/roles/'.$role->uuid.'/permissions', [
            'permission_uuids' => $permissions->pluck('uuid')->all(),
        ], $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $response->assertJsonPath('message', 'Permissions assigned successfully.');

        $assignedNames = $role->fresh()->permissions->pluck('name')->sort()->values()->all();
        $this->assertSame(['clinics-list', 'clinics-show'], $assignedNames);
    }

    public function test_assign_permissions_rejects_unknown_permission_uuid(): void
    {
        $role = Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);

        $response = $this->postJson('/api/v1/roles/'.$role->uuid.'/permissions', [
            'permission_uuids' => ['00000000-0000-0000-0000-000000000000'],
        ], $this->adminHeaders());

        $this->assertEnvelope($response, 422);
        $this->assertCount(0, $role->fresh()->permissions);
    }

    public function test_admin_can_remove_permissions_from_a_role(): void
    {
        $role = Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);
        $permissions = Permission::query()->whereIn('name', ['clinics-list', 'clinics-show'])->get();
        $role->givePermissionTo($permissions);

        $response = $this->deleteJson('/api/v1/roles/'.$role->uuid.'/permissions', [
            'permission_uuids' => [$permissions->firstWhere('name', 'clinics-list')->uuid],
        ], $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $response->assertJsonPath('message', 'Permissions removed successfully.');
        $this->assertSame(['clinics-show'], $role->fresh()->permissions->pluck('name')->all());
    }

    public function test_admin_role_must_retain_all_permissions(): void
    {
        $admin = Role::query()->where('name', 'Admin')->firstOrFail();
        $permission = Permission::query()->firstOrFail();
        $before = $admin->permissions->count();

        $response = $this->deleteJson('/api/v1/roles/'.$admin->uuid.'/permissions', [
            'permission_uuids' => [$permission->uuid],
        ], $this->adminHeaders());

        $this->assertEnvelope($response, 422);
        $this->assertSame($before, $admin->fresh()->permissions->count());
    }

    // ------------------------------------------------------------------
    // Role-to-user assignment
    // ------------------------------------------------------------------

    public function test_admin_can_assign_a_role_to_users(): void
    {
        $role = Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $response = $this->postJson('/api/v1/roles/'.$role->uuid.'/users', [
            'user_uuids' => [$userA->uuid, $userB->uuid],
        ], $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $response->assertJsonPath('message', 'Role assigned successfully.');
        $this->assertTrue($userA->fresh()->hasRole('Doctor'));
        $this->assertTrue($userB->fresh()->hasRole('Doctor'));
    }

    public function test_assign_role_rejects_unknown_user_uuid(): void
    {
        $role = Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);

        $response = $this->postJson('/api/v1/roles/'.$role->uuid.'/users', [
            'user_uuids' => ['00000000-0000-0000-0000-000000000000'],
        ], $this->adminHeaders());

        $this->assertEnvelope($response, 422);
    }

    public function test_admin_can_remove_a_role_from_users(): void
    {
        $role = Role::query()->create(['name' => 'Doctor', 'guard_name' => 'api']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $response = $this->deleteJson('/api/v1/roles/'.$role->uuid.'/users', [
            'user_uuids' => [$user->uuid],
        ], $this->adminHeaders());

        $this->assertEnvelope($response, 200);
        $response->assertJsonPath('message', 'Role removed successfully.');
        $this->assertFalse($user->fresh()->hasRole('Doctor'));
    }

    // ------------------------------------------------------------------
    // Immediate effect of permission changes
    // ------------------------------------------------------------------

    public function test_permission_changes_take_effect_immediately(): void
    {
        $role = Role::query()->create(['name' => 'Registrar', 'guard_name' => 'api']);
        $registrar = User::factory()->create();
        $registrar->assignRole($role);
        $registrarToken = $this->tokenFor($registrar);

        // Without the permission the list endpoint answers 403.
        $this->assertEnvelope(
            $this->getJson('/api/v1/roles', ['Authorization' => 'Bearer '.$registrarToken]),
            403
        );

        // Grant roles-list through the management API; the service clears
        // the Spatie permission cache, so the same token now passes.
        $role->givePermissionTo(Permission::query()->where('name', 'roles-list')->firstOrFail());

        $response = $this->getJson('/api/v1/roles', ['Authorization' => 'Bearer '.$registrarToken]);

        $this->assertEnvelope($response, 200);
    }
}
