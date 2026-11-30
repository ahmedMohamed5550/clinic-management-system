<?php

namespace Tests\Feature\V1;

use App\Models\V1\Appointment;
use App\Models\V1\Clinic;
use App\Models\V1\Doctor;
use App\Models\V1\User;
use Laravel\Passport\Client;
use Tests\TestCase;

/**
 * Clinics module feature spec.
 *
 * Covers the standard CRUD endpoints, the list pagination/sorting contract,
 * the Show Resource's doctors payload, and the approved envelope. Deleting
 * a clinic cascades to its doctor_clinic pivot rows and appointments
 * through the database ON DELETE CASCADE constraints (asserted with
 * assertDatabaseMissing).
 *
 * Authentication follows the real Passport flow (references/testing.md §9):
 * authorization code + PKCE through the seeded First Party PKCE Client,
 * then the POST /oauth/token exchange — never User::createToken().
 */
class ClinicTest extends TestCase
{
    /**
     * An admin user: every test authenticates through the real login flow.
     */
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // The Roles and Permissions Seeder creates the Admin role with all
        // application permissions (including clinics-*).
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
    }

    // ------------------------------------------------------------------
    // Real Passport authentication helpers (references/testing.md §9).
    // ------------------------------------------------------------------

    /**
     * Run the complete login + token exchange flow and return the access
     * token for the given user.
     */
    protected function accessTokenFor(User $user): string
    {
        // Passport's token guard caches the resolved user per process;
        // a stale Bearer header from an earlier in-process request must
        // never ride along on the login call.
        $this->flushHeaders();

        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $clientId = Client::query()
            ->where('name', 'First Party PKCE Client')
            ->where('revoked', false)
            ->sole()
            ->id;

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
            'client_id' => $clientId,
            'redirect_uri' => config('app.url'),
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ])->assertOk();

        $exchange = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => config('app.url'),
            'code' => $login->json('data.code'),
            'code_verifier' => $verifier,
        ])->assertOk();

        return $exchange->json('access_token');
    }

    // ------------------------------------------------------------------
    // Authentication and authorization (references/testing.md §5.4).
    // ------------------------------------------------------------------

    public function test_list_requires_authentication(): void
    {
        $this->getJson('/api/v1/clinics')
            ->assertStatus(401)
            ->assertJsonPath('status_code', 401)
            ->assertJsonStructure(['message', 'status_code', 'data']);
    }

    public function test_list_forbids_users_without_permission(): void
    {
        $user = User::factory()->create(); // no roles, no permissions
        $token = $this->accessTokenFor($user);

        $this->withToken($token)
            ->getJson('/api/v1/clinics')
            ->assertStatus(403)
            ->assertJsonPath('status_code', 403)
            ->assertJsonStructure(['message', 'status_code', 'data']);
    }

    // ------------------------------------------------------------------
    // List (references/testing.md §5.2).
    // ------------------------------------------------------------------

    public function test_list_returns_clinics_newest_first_by_default(): void
    {
        Clinic::factory()->count(3)->create();
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->getJson('/api/v1/clinics');

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Clinics retrieved successfully.')
            ->assertJsonStructure(['message', 'status_code', 'data' => ['data', 'links', 'meta']]);

        $this->assertCount(3, $response->json('data.data'));
        $this->assertSame(
            Clinic::query()->orderByDesc('id')->pluck('uuid')->all(),
            array_column($response->json('data.data'), 'uuid')
        );
    }

    public function test_list_respects_per_page(): void
    {
        Clinic::factory()->count(5)->create();
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->getJson('/api/v1/clinics?per_page=2');

        $response->assertOk()->assertJsonStructure(['data' => ['data', 'links', 'meta']]);

        $this->assertCount(2, $response->json('data.data'));
        $this->assertSame(5, (int) $response->json('data.meta.total'));
        $this->assertSame(3, (int) $response->json('data.meta.last_page'));
        $this->assertSame(2, (int) $response->json('data.meta.per_page'));
    }

    public function test_list_sorts_by_name_ascending(): void
    {
        Clinic::factory()->create(['name' => 'Bravo Clinic']);
        Clinic::factory()->create(['name' => 'Alpha Clinic']);
        Clinic::factory()->create(['name' => 'Charlie Clinic']);
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)
            ->getJson('/api/v1/clinics?sortBy=name&sortDirection=asc');

        $response->assertOk();

        $this->assertSame(
            ['Alpha Clinic', 'Bravo Clinic', 'Charlie Clinic'],
            array_column($response->json('data.data'), 'name')
        );
    }

    public function test_list_falls_back_to_safe_defaults_for_invalid_sort_parameters(): void
    {
        Clinic::factory()->count(2)->create();
        $token = $this->accessTokenFor($this->admin);

        // Invalid sortBy and sortDirection must never cause an SQL error:
        // the approved fallback (id desc) applies.
        $response = $this->withToken($token)
            ->getJson('/api/v1/clinics?sortBy=evil-column;--&sortDirection=UPWARD');

        $response->assertOk()->assertJsonPath('status_code', 200);
        $this->assertCount(2, $response->json('data.data'));
        $this->assertSame(
            Clinic::query()->orderByDesc('id')->pluck('uuid')->all(),
            array_column($response->json('data.data'), 'uuid')
        );
    }

    public function test_list_returns_an_empty_set_for_an_empty_table(): void
    {
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->getJson('/api/v1/clinics');

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonStructure(['data' => ['data', 'links', 'meta']]);

        $this->assertSame([], $response->json('data.data'));
    }

    // ------------------------------------------------------------------
    // Create.
    // ------------------------------------------------------------------

    public function test_store_creates_a_clinic(): void
    {
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->postJson('/api/v1/clinics', [
            'name' => 'Central Clinic',
            'address' => '123 Main Street',
            'phone' => '+1 555 0100',
            'email' => 'info@central.test',
        ]);

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Clinics created successfully.')
            ->assertJsonStructure(['message', 'status_code', 'data']);

        $clinic = Clinic::query()->where('name', 'Central Clinic')->sole();
        $this->assertDatabaseHas('clinics', [
            'uuid' => $clinic->uuid,
            'name' => 'Central Clinic',
            'address' => '123 Main Street',
            'phone' => '+1 555 0100',
            'email' => 'info@central.test',
        ]);

        $this->assertSame($clinic->uuid, $response->json('data.uuid'));
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            (string) $clinic->uuid
        );

        // The database id is never exposed as a public identifier.
        $response->assertJsonMissing(['id' => $clinic->id]);
    }

    public function test_store_ignores_technical_fields_in_the_payload(): void
    {
        $token = $this->accessTokenFor($this->admin);

        $this->withToken($token)
            ->postJson('/api/v1/clinics', [
                'name' => 'Mass Assignment Clinic',
                'id' => 999,
                'uuid' => 'forced-uuid-value',
            ])
            ->assertOk();

        $clinic = Clinic::query()->where('name', 'Mass Assignment Clinic')->sole();

        $this->assertNotSame(999, $clinic->id);
        $this->assertNotSame('forced-uuid-value', $clinic->uuid);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            (string) $clinic->uuid
        );
    }

    public function test_store_validates_the_required_name(): void
    {
        $token = $this->accessTokenFor($this->admin);

        $this->withToken($token)
            ->postJson('/api/v1/clinics', ['address' => 'No name provided'])
            ->assertStatus(422)
            ->assertJsonPath('status_code', 422)
            ->assertJsonStructure(['message', 'status_code', 'data']);

        $this->assertDatabaseCount('clinics', 0);
    }

    public function test_store_rejects_an_invalid_email(): void
    {
        $token = $this->accessTokenFor($this->admin);

        $this->withToken($token)
            ->postJson('/api/v1/clinics', ['name' => 'Bad Email Clinic', 'email' => 'not-an-email'])
            ->assertStatus(422)
            ->assertJsonPath('status_code', 422);

        $this->assertDatabaseCount('clinics', 0);
    }

    // ------------------------------------------------------------------
    // Show.
    // ------------------------------------------------------------------

    public function test_show_returns_a_clinic_with_its_doctors(): void
    {
        $clinic = Clinic::factory()->create();
        $cardiologist = Doctor::factory()->create(['name' => 'Dr. Heart', 'specialty' => 'Cardiology']);
        $neurologist = Doctor::factory()->create(['name' => 'Dr. Brain', 'specialty' => 'Neurology']);
        $clinic->doctors()->attach([$cardiologist->id, $neurologist->id]);

        $this->assertDatabaseCount('doctor_clinic', 2);

        $token = $this->accessTokenFor($this->admin);
        $response = $this->withToken($token)->getJson("/api/v1/clinics/{$clinic->uuid}");

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Clinics retrieved successfully.')
            ->assertJsonStructure(['message', 'status_code', 'data']);

        $this->assertSame($clinic->uuid, $response->json('data.uuid'));
        $this->assertSame($clinic->name, $response->json('data.name'));

        $doctors = $response->json('data.doctors');
        $this->assertCount(2, $doctors);
        $this->assertEqualsCanonicalizing(
            [$cardiologist->uuid, $neurologist->uuid],
            array_column($doctors, 'uuid')
        );
        $this->assertEqualsCanonicalizing(
            ['Cardiology', 'Neurology'],
            array_column($doctors, 'specialty')
        );
        foreach ($doctors as $doctor) {
            $this->assertArrayNotHasKey('id', $doctor);
        }

        $response->assertJsonMissing(['id' => $clinic->id]);
    }

    public function test_show_returns_404_for_an_unknown_uuid(): void
    {
        $token = $this->accessTokenFor($this->admin);

        $this->withToken($token)
            ->getJson('/api/v1/clinics/00000000-0000-0000-0000-000000000000')
            ->assertStatus(404)
            ->assertJsonPath('status_code', 404)
            ->assertJsonStructure(['message', 'status_code', 'data']);
    }

    // ------------------------------------------------------------------
    // Update.
    // ------------------------------------------------------------------

    public function test_update_updates_a_clinic(): void
    {
        $clinic = Clinic::factory()->create(['name' => 'Old Name']);
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->putJson("/api/v1/clinics/{$clinic->uuid}", [
            'name' => 'New Name',
            'email' => 'new@central.test',
        ]);

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Clinics updated successfully.');

        $this->assertDatabaseHas('clinics', [
            'uuid' => $clinic->uuid,
            'name' => 'New Name',
            'email' => 'new@central.test',
        ]);
    }

    public function test_update_ignores_technical_fields_in_the_payload(): void
    {
        $clinic = Clinic::factory()->create();
        $originalUuid = $clinic->uuid;
        $token = $this->accessTokenFor($this->admin);

        $this->withToken($token)
            ->putJson("/api/v1/clinics/{$clinic->uuid}", [
                'name' => 'Renamed Clinic',
                'id' => 999,
                'uuid' => 'hacked-uuid-value',
            ])
            ->assertOk();

        $clinic->refresh();

        $this->assertSame('Renamed Clinic', $clinic->name);
        $this->assertNotSame(999, $clinic->id);
        $this->assertSame($originalUuid, $clinic->uuid);
    }

    public function test_update_validates_the_payload(): void
    {
        $clinic = Clinic::factory()->create(['name' => 'Original Name']);
        $token = $this->accessTokenFor($this->admin);

        $this->withToken($token)
            ->putJson("/api/v1/clinics/{$clinic->uuid}", ['email' => 'not-an-email'])
            ->assertStatus(422)
            ->assertJsonPath('status_code', 422)
            ->assertJsonStructure(['message', 'status_code', 'data']);

        // The failed update must not change the stored record.
        $this->assertDatabaseHas('clinics', [
            'uuid' => $clinic->uuid,
            'name' => 'Original Name',
            'email' => $clinic->email,
        ]);
    }

    public function test_update_returns_404_for_an_unknown_uuid(): void
    {
        $token = $this->accessTokenFor($this->admin);

        $this->withToken($token)
            ->putJson('/api/v1/clinics/00000000-0000-0000-0000-000000000000', ['name' => 'Nobody'])
            ->assertStatus(404)
            ->assertJsonPath('status_code', 404);
    }

    // ------------------------------------------------------------------
    // Delete and cascade behavior (references/testing.md §5.2).
    // ------------------------------------------------------------------

    public function test_destroy_deletes_a_clinic_and_cascades_to_pivot_and_appointments(): void
    {
        // The appointment factory guarantees a doctor/clinic pair associated
        // through the doctor_clinic pivot (references/testing.md §7).
        $appointment = Appointment::factory()->create();
        $clinic = $appointment->clinic;
        $doctor = $appointment->doctor;

        $this->assertDatabaseCount('appointments', 1);
        $this->assertDatabaseCount('doctor_clinic', 1);

        $token = $this->accessTokenFor($this->admin);
        $response = $this->withToken($token)->deleteJson("/api/v1/clinics/{$clinic->uuid}");

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Clinics deleted successfully.');

        $this->assertDatabaseMissing('clinics', ['uuid' => $clinic->uuid]);
        $this->assertDatabaseMissing('doctor_clinic', ['clinic_id' => $clinic->id]);
        $this->assertDatabaseMissing('appointments', ['uuid' => $appointment->uuid]);

        // Only the dependent rows cascade — the doctor itself remains.
        $this->assertDatabaseHas('doctors', ['uuid' => $doctor->uuid]);
    }

    public function test_destroy_returns_404_for_an_unknown_uuid(): void
    {
        $token = $this->accessTokenFor($this->admin);

        $this->withToken($token)
            ->deleteJson('/api/v1/clinics/00000000-0000-0000-0000-000000000000')
            ->assertStatus(404)
            ->assertJsonPath('status_code', 404);
    }

    // ------------------------------------------------------------------
    // Bulk delete — all-or-nothing (references/testing.md §5.2).
    // ------------------------------------------------------------------

    public function test_bulk_delete_removes_all_requested_clinics(): void
    {
        $clinics = Clinic::factory()->count(2)->create();
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->deleteJson('/api/v1/clinics/bulk-delete', [
            'uuids' => $clinics->pluck('uuid')->all(),
        ]);

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Clinics deleted successfully.');

        foreach ($clinics as $clinic) {
            $this->assertDatabaseMissing('clinics', ['uuid' => $clinic->uuid]);
        }
        $this->assertDatabaseCount('clinics', 0);
    }

    public function test_bulk_delete_is_all_or_nothing_when_a_uuid_is_missing(): void
    {
        $clinics = Clinic::factory()->count(2)->create();
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->deleteJson('/api/v1/clinics/bulk-delete', [
            'uuids' => [$clinics[0]->uuid, '00000000-0000-0000-0000-000000000000'],
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status_code', 422)
            ->assertJsonStructure(['message', 'status_code', 'data']);

        // No partial delete: both clinics must still exist.
        $this->assertDatabaseCount('clinics', 2);
        $this->assertDatabaseHas('clinics', ['uuid' => $clinics[0]->uuid]);
        $this->assertDatabaseHas('clinics', ['uuid' => $clinics[1]->uuid]);
    }
}
