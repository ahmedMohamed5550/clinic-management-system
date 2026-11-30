<?php

namespace Tests\Feature\V1;

use App\Enums\AppointmentStatus;
use App\Models\V1\Appointment;
use App\Models\V1\Clinic;
use App\Models\V1\Doctor;
use App\Models\V1\User;
use Laravel\Passport\Client;
use Tests\TestCase;

/**
 * Appointments module feature spec.
 *
 * Patients are identified by manual details (no user account). Every
 * appointment references a doctor AND a clinic, and the doctor must be
 * associated with the appointment's clinic through the doctor_clinic
 * pivot — the spec covers this business rule on create and on update
 * (including the effective-pair re-validation when only one side of the
 * pair changes). Also covers the AppointmentStatus enum (default
 * `scheduled`, explicit `completed`/`cancelled`), the status/doctor_uuid/
 * clinic_uuid list filters, the Show Resource's doctor and clinic objects,
 * and all-or-nothing bulk delete.
 *
 * Authentication follows the real Passport flow (references/testing.md §9):
 * authorization code + PKCE through the seeded First Party PKCE Client,
 * then the POST /oauth/token exchange — never User::createToken().
 */
class AppointmentTest extends TestCase
{
    /**
     * An admin user: every test authenticates through the real login flow.
     */
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // The Roles and Permissions Seeder creates the Admin role with all
        // application permissions (including appointments-*).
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
    // Business-rule helpers.
    // ------------------------------------------------------------------

    /**
     * Create a doctor associated with a clinic through the doctor_clinic
     * pivot — the only valid input pair for an appointment.
     */
    protected function associatedDoctorAndClinic(): array
    {
        $clinic = Clinic::factory()->create();
        $doctor = Doctor::factory()->create();
        $clinic->doctors()->attach($doctor);

        return [$doctor, $clinic];
    }

    /**
     * A minimal valid appointment payload for the given pair.
     */
    protected function appointmentPayload(Doctor $doctor, Clinic $clinic, array $overrides = []): array
    {
        return array_merge([
            'doctor_uuid' => $doctor->uuid,
            'clinic_uuid' => $clinic->uuid,
            'patient_name' => 'John Doe',
            'patient_phone' => '+1 555 0100',
            'patient_notes' => 'Annual checkup',
            'scheduled_at' => '2026-12-15 10:00:00',
        ], $overrides);
    }

    // ------------------------------------------------------------------
    // Authentication and authorization (references/testing.md §5.4).
    // ------------------------------------------------------------------

    public function test_list_requires_authentication(): void
    {
        $this->getJson('/api/v1/appointments')
            ->assertStatus(401)
            ->assertJsonPath('status_code', 401)
            ->assertJsonStructure(['message', 'status_code', 'data']);
    }

    public function test_list_forbids_users_without_permission(): void
    {
        $user = User::factory()->create(); // no roles, no permissions
        $token = $this->accessTokenFor($user);

        $this->withToken($token)
            ->getJson('/api/v1/appointments')
            ->assertStatus(403)
            ->assertJsonPath('status_code', 403)
            ->assertJsonStructure(['message', 'status_code', 'data']);
    }

    // ------------------------------------------------------------------
    // Create and the doctor/clinic association business rule.
    // ------------------------------------------------------------------

    public function test_store_creates_an_appointment_with_the_default_status(): void
    {
        [$doctor, $clinic] = $this->associatedDoctorAndClinic();
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->postJson('/api/v1/appointments', $this->appointmentPayload($doctor, $clinic));

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Appointments created successfully.')
            ->assertJsonStructure(['message', 'status_code', 'data']);

        $this->assertDatabaseHas('appointments', [
            'doctor_id' => $doctor->id,
            'clinic_id' => $clinic->id,
            'patient_name' => 'John Doe',
            'patient_phone' => '+1 555 0100',
            'patient_notes' => 'Annual checkup',
            'status' => 'scheduled',
        ]);

        $this->assertSame('scheduled', $response->json('data.status'));
        $this->assertNotNull($response->json('data.uuid'));

        // The database id is never exposed as a public identifier.
        $appointment = Appointment::query()->where('patient_name', 'John Doe')->sole();
        $response->assertJsonMissing(['id' => $appointment->id]);
    }

    public function test_store_creates_an_appointment_with_an_explicit_status(): void
    {
        [$doctor, $clinic] = $this->associatedDoctorAndClinic();
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->postJson('/api/v1/appointments', $this->appointmentPayload($doctor, $clinic, [
            'status' => AppointmentStatus::COMPLETED->value,
        ]));

        $response->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertDatabaseHas('appointments', [
            'patient_name' => 'John Doe',
            'status' => 'completed',
        ]);
    }

    public function test_store_rejects_a_doctor_not_associated_with_the_clinic(): void
    {
        // A doctor and a clinic that exist but are NOT attached to each
        // other through the doctor_clinic pivot.
        $doctor = Doctor::factory()->create();
        $clinic = Clinic::factory()->create();
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->postJson('/api/v1/appointments', $this->appointmentPayload($doctor, $clinic));

        $response->assertStatus(422)
            ->assertJsonPath('status_code', 422)
            ->assertJsonStructure(['message', 'status_code', 'data']);

        $this->assertSame(
            'The selected doctor is not associated with the selected clinic.',
            $response->json('data.doctor_uuid.0')
        );

        // The violation must leave no partial data behind.
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_store_validates_the_payload(): void
    {
        [$doctor, $clinic] = $this->associatedDoctorAndClinic();
        $token = $this->accessTokenFor($this->admin);

        // Missing required fields.
        $this->withToken($token)
            ->postJson('/api/v1/appointments', [])
            ->assertStatus(422)
            ->assertJsonPath('status_code', 422);

        // Unknown doctor uuid.
        $this->withToken($token)
            ->postJson('/api/v1/appointments', $this->appointmentPayload($doctor, $clinic, [
                'doctor_uuid' => '00000000-0000-0000-0000-000000000000',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('status_code', 422);

        // Unknown clinic uuid.
        $this->withToken($token)
            ->postJson('/api/v1/appointments', $this->appointmentPayload($doctor, $clinic, [
                'clinic_uuid' => '00000000-0000-0000-0000-000000000000',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('status_code', 422);

        // Status outside the AppointmentStatus enum values.
        $this->withToken($token)
            ->postJson('/api/v1/appointments', $this->appointmentPayload($doctor, $clinic, [
                'status' => 'postponed',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('status_code', 422)
            ->assertJsonStructure(['message', 'status_code', 'data']);

        $this->assertDatabaseCount('appointments', 0);
    }

    // ------------------------------------------------------------------
    // List and filters.
    // ------------------------------------------------------------------

    public function test_list_returns_appointments_newest_first_by_default(): void
    {
        Appointment::factory()->count(3)->create();
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->getJson('/api/v1/appointments');

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Appointments retrieved successfully.')
            ->assertJsonStructure(['message', 'status_code', 'data' => ['data', 'links', 'meta']]);

        $this->assertCount(3, $response->json('data.data'));
        $this->assertSame(
            Appointment::query()->orderByDesc('id')->pluck('uuid')->all(),
            array_column($response->json('data.data'), 'uuid')
        );
    }

    public function test_list_sorts_by_scheduled_at_ascending(): void
    {
        Appointment::factory()->create(['patient_name' => 'Later Patient', 'scheduled_at' => '2026-12-20 09:00:00']);
        Appointment::factory()->create(['patient_name' => 'First Patient', 'scheduled_at' => '2026-12-10 09:00:00']);
        Appointment::factory()->create(['patient_name' => 'Middle Patient', 'scheduled_at' => '2026-12-15 09:00:00']);
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)
            ->getJson('/api/v1/appointments?sortBy=scheduled_at&sortDirection=asc');

        $response->assertOk();

        $this->assertSame(
            ['First Patient', 'Middle Patient', 'Later Patient'],
            array_column($response->json('data.data'), 'patient_name')
        );
    }

    public function test_list_falls_back_to_safe_defaults_for_invalid_sort_parameters(): void
    {
        Appointment::factory()->count(2)->create();
        $token = $this->accessTokenFor($this->admin);

        // Invalid sortBy and sortDirection must never cause an SQL error:
        // the approved fallback (id desc) applies.
        $response = $this->withToken($token)
            ->getJson('/api/v1/appointments?sortBy=evil-column;--&sortDirection=UPWARD');

        $response->assertOk()->assertJsonPath('status_code', 200);
        $this->assertCount(2, $response->json('data.data'));
    }

    public function test_list_filters_by_status(): void
    {
        $scheduled = Appointment::factory()->create();
        $completed = Appointment::factory()->create(['status' => AppointmentStatus::COMPLETED->value]);
        $cancelled = Appointment::factory()->create(['status' => AppointmentStatus::CANCELLED->value]);
        $token = $this->accessTokenFor($this->admin);

        $completedResponse = $this->withToken($token)->getJson('/api/v1/appointments?status=completed');
        $completedResponse->assertOk();
        $this->assertCount(1, $completedResponse->json('data.data'));
        $this->assertSame($completed->uuid, $completedResponse->json('data.data.0.uuid'));

        $cancelledResponse = $this->withToken($token)->getJson('/api/v1/appointments?status=cancelled');
        $cancelledResponse->assertOk();
        $this->assertCount(1, $cancelledResponse->json('data.data'));
        $this->assertSame($cancelled->uuid, $cancelledResponse->json('data.data.0.uuid'));

        // The unscheduled-but-created scheduled appointment never matches
        // the other statuses.
        $this->assertDatabaseHas('appointments', ['uuid' => $scheduled->uuid, 'status' => 'scheduled']);
    }

    public function test_list_filters_by_doctor_uuid_and_clinic_uuid(): void
    {
        $first = Appointment::factory()->create();
        $second = Appointment::factory()->create();
        $token = $this->accessTokenFor($this->admin);

        $doctorResponse = $this->withToken($token)
            ->getJson("/api/v1/appointments?doctor_uuid={$first->doctor->uuid}");
        $doctorResponse->assertOk();
        $this->assertCount(1, $doctorResponse->json('data.data'));
        $this->assertSame($first->uuid, $doctorResponse->json('data.data.0.uuid'));

        $clinicResponse = $this->withToken($token)
            ->getJson("/api/v1/appointments?clinic_uuid={$second->clinic->uuid}");
        $clinicResponse->assertOk();
        $this->assertCount(1, $clinicResponse->json('data.data'));
        $this->assertSame($second->uuid, $clinicResponse->json('data.data.0.uuid'));
    }

    // ------------------------------------------------------------------
    // Show.
    // ------------------------------------------------------------------

    public function test_show_returns_an_appointment_with_doctor_and_clinic(): void
    {
        $appointment = Appointment::factory()->create([
            'patient_name' => 'Jane Roe',
            'status' => AppointmentStatus::COMPLETED->value,
        ]);
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->getJson("/api/v1/appointments/{$appointment->uuid}");

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Appointments retrieved successfully.');

        $this->assertSame($appointment->uuid, $response->json('data.uuid'));
        $this->assertSame('Jane Roe', $response->json('data.patient_name'));
        $this->assertSame('completed', $response->json('data.status'));

        $doctor = $response->json('data.doctor');
        $this->assertSame($appointment->doctor->uuid, $doctor['uuid']);
        $this->assertSame($appointment->doctor->name, $doctor['name']);
        $this->assertArrayHasKey('specialty', $doctor);
        $this->assertArrayNotHasKey('id', $doctor);

        $clinic = $response->json('data.clinic');
        $this->assertSame($appointment->clinic->uuid, $clinic['uuid']);
        $this->assertSame($appointment->clinic->name, $clinic['name']);
        $this->assertArrayNotHasKey('id', $clinic);

        $response->assertJsonMissing(['id' => $appointment->id]);
    }

    public function test_show_returns_404_for_an_unknown_uuid(): void
    {
        $token = $this->accessTokenFor($this->admin);

        $this->withToken($token)
            ->getJson('/api/v1/appointments/00000000-0000-0000-0000-000000000000')
            ->assertStatus(404)
            ->assertJsonPath('status_code', 404)
            ->assertJsonStructure(['message', 'status_code', 'data']);
    }

    // ------------------------------------------------------------------
    // Update and the effective-pair re-validation.
    // ------------------------------------------------------------------

    public function test_update_updates_appointment_fields(): void
    {
        $appointment = Appointment::factory()->create();
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->putJson("/api/v1/appointments/{$appointment->uuid}", [
            'patient_name' => 'Jane Roe Updated',
            'patient_notes' => 'Rescheduled to the morning',
            'scheduled_at' => '2026-12-16 09:30:00',
            'status' => AppointmentStatus::CANCELLED->value,
        ]);

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Appointments updated successfully.');

        $this->assertDatabaseHas('appointments', [
            'uuid' => $appointment->uuid,
            'patient_name' => 'Jane Roe Updated',
            'patient_notes' => 'Rescheduled to the morning',
            'status' => 'cancelled',
        ]);
    }

    public function test_update_accepts_a_new_associated_doctor_clinic_pair(): void
    {
        $appointment = Appointment::factory()->create();
        $newClinic = Clinic::factory()->create();
        $newDoctor = Doctor::factory()->create();
        $newClinic->doctors()->attach($newDoctor);
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->putJson("/api/v1/appointments/{$appointment->uuid}", [
            'doctor_uuid' => $newDoctor->uuid,
            'clinic_uuid' => $newClinic->uuid,
        ]);

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Appointments updated successfully.');

        $this->assertDatabaseHas('appointments', [
            'uuid' => $appointment->uuid,
            'doctor_id' => $newDoctor->id,
            'clinic_id' => $newClinic->id,
        ]);
    }

    public function test_update_accepts_a_doctor_already_associated_with_the_current_clinic(): void
    {
        // Effective pair: new doctor (provided) + current clinic (record).
        $appointment = Appointment::factory()->create();
        $newDoctor = Doctor::factory()->create();
        $appointment->clinic->doctors()->attach($newDoctor);
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->putJson("/api/v1/appointments/{$appointment->uuid}", [
            'doctor_uuid' => $newDoctor->uuid,
        ]);

        $response->assertOk()->assertJsonPath('message', 'Appointments updated successfully.');

        $this->assertDatabaseHas('appointments', [
            'uuid' => $appointment->uuid,
            'doctor_id' => $newDoctor->id,
            'clinic_id' => $appointment->clinic->id,
        ]);
    }

    public function test_update_rejects_a_doctor_not_associated_with_the_current_clinic(): void
    {
        // Effective pair: new doctor (provided) + current clinic (record),
        // but the new doctor is not attached to the clinic.
        $appointment = Appointment::factory()->create();
        $unrelatedDoctor = Doctor::factory()->create();
        $originalDoctorId = $appointment->doctor_id;
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->putJson("/api/v1/appointments/{$appointment->uuid}", [
            'doctor_uuid' => $unrelatedDoctor->uuid,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status_code', 422);

        $this->assertSame(
            'The selected doctor is not associated with the selected clinic.',
            $response->json('data.doctor_uuid.0')
        );

        // Nothing changed.
        $this->assertDatabaseHas('appointments', [
            'uuid' => $appointment->uuid,
            'doctor_id' => $originalDoctorId,
        ]);
    }

    public function test_update_rejects_a_clinic_the_current_doctor_is_not_associated_with(): void
    {
        // Effective pair: current doctor (record) + new clinic (provided),
        // but the current doctor is not attached to the new clinic.
        $appointment = Appointment::factory()->create();
        $unrelatedClinic = Clinic::factory()->create();
        $originalClinicId = $appointment->clinic_id;
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->putJson("/api/v1/appointments/{$appointment->uuid}", [
            'clinic_uuid' => $unrelatedClinic->uuid,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status_code', 422);

        $this->assertSame(
            'The selected doctor is not associated with the selected clinic.',
            $response->json('data.doctor_uuid.0')
        );

        // Nothing changed.
        $this->assertDatabaseHas('appointments', [
            'uuid' => $appointment->uuid,
            'clinic_id' => $originalClinicId,
        ]);
    }

    public function test_update_ignores_technical_fields_in_the_payload(): void
    {
        $appointment = Appointment::factory()->create();
        $originalUuid = $appointment->uuid;
        $token = $this->accessTokenFor($this->admin);

        $this->withToken($token)
            ->putJson("/api/v1/appointments/{$appointment->uuid}", [
                'patient_name' => 'Renamed Patient',
                'id' => 999,
                'uuid' => 'hacked-uuid-value',
            ])
            ->assertOk();

        $appointment->refresh();

        $this->assertSame('Renamed Patient', $appointment->patient_name);
        $this->assertNotSame(999, $appointment->id);
        $this->assertSame($originalUuid, $appointment->uuid);
    }

    public function test_update_returns_404_for_an_unknown_uuid(): void
    {
        $token = $this->accessTokenFor($this->admin);

        $this->withToken($token)
            ->putJson('/api/v1/appointments/00000000-0000-0000-0000-000000000000', [
                'patient_name' => 'Nobody',
            ])
            ->assertStatus(404)
            ->assertJsonPath('status_code', 404);
    }

    // ------------------------------------------------------------------
    // Delete (references/testing.md §5.2).
    // ------------------------------------------------------------------

    public function test_destroy_deletes_an_appointment(): void
    {
        $appointment = Appointment::factory()->create();
        $this->assertDatabaseCount('appointments', 1);

        $token = $this->accessTokenFor($this->admin);
        $response = $this->withToken($token)->deleteJson("/api/v1/appointments/{$appointment->uuid}");

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Appointments deleted successfully.');

        $this->assertDatabaseMissing('appointments', ['uuid' => $appointment->uuid]);
        $this->assertDatabaseCount('appointments', 0);

        // The referenced doctor and clinic are untouched.
        $this->assertDatabaseHas('doctors', ['uuid' => $appointment->doctor->uuid]);
        $this->assertDatabaseHas('clinics', ['uuid' => $appointment->clinic->uuid]);
    }

    public function test_destroy_returns_404_for_an_unknown_uuid(): void
    {
        $token = $this->accessTokenFor($this->admin);

        $this->withToken($token)
            ->deleteJson('/api/v1/appointments/00000000-0000-0000-0000-000000000000')
            ->assertStatus(404)
            ->assertJsonPath('status_code', 404);
    }

    // ------------------------------------------------------------------
    // Bulk delete — all-or-nothing (references/testing.md §5.2).
    // ------------------------------------------------------------------

    public function test_bulk_delete_removes_all_requested_appointments(): void
    {
        $appointments = Appointment::factory()->count(2)->create();
        $this->assertDatabaseCount('appointments', 2);

        $token = $this->accessTokenFor($this->admin);
        $response = $this->withToken($token)->deleteJson('/api/v1/appointments/bulk-delete', [
            'uuids' => $appointments->pluck('uuid')->all(),
        ]);

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('message', 'Appointments deleted successfully.');

        foreach ($appointments as $appointment) {
            $this->assertDatabaseMissing('appointments', ['uuid' => $appointment->uuid]);
        }
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_bulk_delete_is_all_or_nothing_when_a_uuid_is_missing(): void
    {
        $appointments = Appointment::factory()->count(2)->create();
        $token = $this->accessTokenFor($this->admin);

        $response = $this->withToken($token)->deleteJson('/api/v1/appointments/bulk-delete', [
            'uuids' => [$appointments[0]->uuid, '00000000-0000-0000-0000-000000000000'],
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status_code', 422)
            ->assertJsonStructure(['message', 'status_code', 'data']);

        // No partial delete: both appointments must still exist.
        $this->assertDatabaseCount('appointments', 2);
        $this->assertDatabaseHas('appointments', ['uuid' => $appointments[0]->uuid]);
        $this->assertDatabaseHas('appointments', ['uuid' => $appointments[1]->uuid]);
    }
}
