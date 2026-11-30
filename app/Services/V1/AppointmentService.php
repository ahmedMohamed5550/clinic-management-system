<?php

namespace App\Services\V1;

use App\Enums\AppointmentStatus;
use App\Helpers\Helpers;
use App\Http\Resources\V1\Appointment\AppointmentListResource;
use App\Models\V1\Appointment;
use App\Models\V1\Clinic;
use App\Models\V1\Doctor;
use App\Models\V1\DoctorClinic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Business logic and database queries of the Appointments module.
 *
 * Patients are identified by manual details (no user account). Every
 * appointment references a doctor AND a clinic, and the doctor must be
 * associated with the appointment's clinic through the doctor_clinic
 * pivot — this service resolves the public uuids into the internal
 * foreign keys and enforces that association. Every write operation runs
 * inside DB::transaction() (SKILL.md, Database Transactions); read-only
 * operations do not.
 */
class AppointmentService
{
    /**
     * Columns the appointments list may be sorted by; anything else falls
     * back to `id` so a request value can never control SQL sorting.
     *
     * @var list<string>
     */
    protected array $sortableColumns = ['id', 'uuid', 'scheduled_at', 'status', 'created_at'];

    /**
     * Paginated, sorted appointments list transformed through the List
     * Resource. Supports the `status` (AppointmentStatus value),
     * `doctor_uuid`, and `clinic_uuid` filters.
     *
     * @return array<string, mixed> Laravel paginator structure: data, links, meta.
     */
    public function index(Request $request): array
    {
        $params = Helpers::getBasicRequestParams($request);

        $sortBy = in_array($params['sortBy'], $this->sortableColumns, true)
            ? $params['sortBy']
            : 'id';
        $sortDirection = strtolower((string) $params['sortDirection']) === 'asc'
            ? 'asc'
            : 'desc';

        $query = Appointment::query();

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('doctor_uuid')) {
            $doctorUuid = (string) $request->input('doctor_uuid');

            $query->whereHas('doctor', function ($doctors) use ($doctorUuid) {
                $doctors->where('doctors.uuid', $doctorUuid);
            });
        }

        if ($request->filled('clinic_uuid')) {
            $clinicUuid = (string) $request->input('clinic_uuid');

            $query->whereHas('clinic', function ($clinics) use ($clinicUuid) {
                $clinics->where('clinics.uuid', $clinicUuid);
            });
        }

        $appointments = $query
            ->orderBy($sortBy, $sortDirection)
            ->paginate($params['per_page']);

        return AppointmentListResource::collection($appointments)->response()->getData(true);
    }

    /**
     * A single appointment by uuid, with its doctor and clinic loaded for
     * the Show Resource.
     */
    public function show(string $uuid): Appointment
    {
        return Appointment::query()
            ->with(['doctor', 'clinic'])
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /**
     * Create an appointment: resolve the doctor/clinic uuids into internal
     * ids, verify the doctor is associated with the clinic (422 on
     * violation), and write inside one transaction. `status` defaults to
     * `scheduled` when absent.
     */
    public function store(array $data): Appointment
    {
        return DB::transaction(function () use ($data) {
            $doctor = Doctor::query()->where('uuid', $data['doctor_uuid'])->firstOrFail();
            $clinic = Clinic::query()->where('uuid', $data['clinic_uuid'])->firstOrFail();

            $this->assertDoctorIsAssociatedWithClinic($doctor, $clinic);

            return Appointment::create([
                'doctor_id' => $doctor->id,
                'clinic_id' => $clinic->id,
                'patient_name' => $data['patient_name'],
                'patient_phone' => $data['patient_phone'] ?? null,
                'patient_notes' => $data['patient_notes'] ?? null,
                'scheduled_at' => $data['scheduled_at'],
                'status' => $data['status'] ?? AppointmentStatus::SCHEDULED->value,
            ]);
        });
    }

    /**
     * Update an appointment identified by uuid. When `doctor_uuid` or
     * `clinic_uuid` is present, the doctor/clinic association is
     * re-validated using the effective pair (the provided value or the
     * record's current other side) — 422 on violation. All writes run
     * inside one transaction.
     */
    public function update(string $uuid, array $data): Appointment
    {
        return DB::transaction(function () use ($uuid, $data) {
            $appointment = Appointment::query()->where('uuid', $uuid)->firstOrFail();

            $doctor = array_key_exists('doctor_uuid', $data)
                ? Doctor::query()->where('uuid', $data['doctor_uuid'])->firstOrFail()
                : $appointment->doctor;

            $clinic = array_key_exists('clinic_uuid', $data)
                ? Clinic::query()->where('uuid', $data['clinic_uuid'])->firstOrFail()
                : $appointment->clinic;

            $this->assertDoctorIsAssociatedWithClinic($doctor, $clinic);

            $appointment->update([
                'doctor_id' => $doctor->id,
                'clinic_id' => $clinic->id,
                'patient_name' => $data['patient_name'] ?? $appointment->patient_name,
                'patient_phone' => array_key_exists('patient_phone', $data)
                    ? $data['patient_phone']
                    : $appointment->patient_phone,
                'patient_notes' => array_key_exists('patient_notes', $data)
                    ? $data['patient_notes']
                    : $appointment->patient_notes,
                'scheduled_at' => $data['scheduled_at'] ?? $appointment->scheduled_at,
                'status' => $data['status'] ?? $appointment->status->value,
            ]);

            return $appointment;
        });
    }

    /**
     * Delete a single appointment identified by uuid.
     */
    public function destroy(string $uuid): void
    {
        DB::transaction(function () use ($uuid) {
            Appointment::query()->where('uuid', $uuid)->firstOrFail()->delete();
        });
    }

    /**
     * Bulk delete appointments by a collection of uuids.
     *
     * All-or-nothing: when any uuid does not exist, the whole operation
     * fails inside the transaction and nothing is deleted.
     *
     * @param  list<string>  $uuids
     */
    public function bulkDelete(array $uuids): void
    {
        DB::transaction(function () use ($uuids) {
            if (count($uuids) === 0) {
                throw ValidationException::withMessages([
                    'uuids' => ['The uuids field is required.'],
                ]);
            }

            $existingCount = Appointment::query()->whereIn('uuid', $uuids)->count();

            if (count($uuids) !== $existingCount) {
                throw ValidationException::withMessages([
                    'uuids' => ['One or more of the selected appointments do not exist.'],
                ]);
            }

            Appointment::query()->whereIn('uuid', $uuids)->delete();
        });
    }

    /**
     * Business rule: the doctor must be associated with the clinic through
     * the doctor_clinic pivot. Raises a validation error (422) with the
     * approved English message when violated.
     */
    protected function assertDoctorIsAssociatedWithClinic(Doctor $doctor, Clinic $clinic): void
    {
        $associated = DoctorClinic::query()
            ->where('doctor_id', $doctor->id)
            ->where('clinic_id', $clinic->id)
            ->exists();

        if (! $associated) {
            throw ValidationException::withMessages([
                'doctor_uuid' => ['The selected doctor is not associated with the selected clinic.'],
            ]);
        }
    }
}
