<?php

namespace App\Services\V1;

use App\Helpers\Helpers;
use App\Http\Resources\V1\Doctor\DoctorListResource;
use App\Models\V1\Clinic;
use App\Models\V1\Doctor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Business logic and database queries of the Doctors module.
 *
 * Every write operation (including the doctor_clinic pivot sync) runs
 * inside DB::transaction() (SKILL.md, Database Transactions). Read-only
 * operations do not.
 */
class DoctorService
{
    /**
     * Columns the doctors list may be sorted by; anything else falls back
     * to `id` so a request value can never control SQL sorting.
     *
     * @var list<string>
     */
    protected array $sortableColumns = ['id', 'uuid', 'name', 'created_at'];

    /**
     * Paginated, sorted doctors list transformed through the List Resource.
     * Supports the `clinic_uuid` filter: only doctors associated with the
     * given clinic (doctor_clinic pivot) are returned.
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

        $query = Doctor::query();

        if ($request->filled('clinic_uuid')) {
            $clinicUuid = (string) $request->input('clinic_uuid');

            $query->whereHas('clinics', function ($clinics) use ($clinicUuid) {
                $clinics->where('clinics.uuid', $clinicUuid);
            });
        }

        $doctors = $query
            ->orderBy($sortBy, $sortDirection)
            ->paginate($params['per_page']);

        return DoctorListResource::collection($doctors)->response()->getData(true);
    }

    /**
     * A single doctor by uuid, with its associated clinics loaded for the
     * Show Resource.
     */
    public function show(string $uuid): Doctor
    {
        return Doctor::query()
            ->with('clinics')
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /**
     * Create a doctor and sync the doctor_clinic pivot with the validated
     * clinic uuids (resolved into internal ids) inside one transaction.
     */
    public function store(array $data): Doctor
    {
        return DB::transaction(function () use ($data) {
            $doctor = Doctor::create(collect($data)->except('clinic_uuids')->all());

            if (array_key_exists('clinic_uuids', $data)) {
                $this->syncClinics($doctor, $data['clinic_uuids']);
            }

            return $doctor;
        });
    }

    /**
     * Update a doctor identified by uuid. When `clinic_uuids` is present,
     * the doctor_clinic pivot is re-synced inside the update transaction;
     * when it is absent, the current clinic associations are kept.
     */
    public function update(string $uuid, array $data): Doctor
    {
        return DB::transaction(function () use ($uuid, $data) {
            $doctor = Doctor::query()->where('uuid', $uuid)->firstOrFail();

            $doctor->update(collect($data)->except('clinic_uuids')->all());

            if (array_key_exists('clinic_uuids', $data)) {
                $this->syncClinics($doctor, $data['clinic_uuids']);
            }

            return $doctor;
        });
    }

    /**
     * Delete a single doctor identified by uuid. The doctor_clinic pivot
     * rows and the doctor's appointments are removed by the FK
     * ON DELETE CASCADE constraints.
     */
    public function destroy(string $uuid): void
    {
        DB::transaction(function () use ($uuid) {
            Doctor::query()->where('uuid', $uuid)->firstOrFail()->delete();
        });
    }

    /**
     * Bulk delete doctors by a collection of uuids.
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

            $existingCount = Doctor::query()->whereIn('uuid', $uuids)->count();

            if (count($uuids) !== $existingCount) {
                throw ValidationException::withMessages([
                    'uuids' => ['One or more of the selected doctors do not exist.'],
                ]);
            }

            Doctor::query()->whereIn('uuid', $uuids)->delete();
        });
    }

    /**
     * Resolve the clinic uuids into internal ids and sync the doctor's
     * doctor_clinic pivot. The custom DoctorClinic pivot model generates
     * each new pivot row's uuid (attach saves through the pivot model).
     *
     * @param  list<string>  $clinicUuids
     */
    protected function syncClinics(Doctor $doctor, array $clinicUuids): void
    {
        $clinicIds = Clinic::query()
            ->whereIn('uuid', $clinicUuids)
            ->pluck('id')
            ->all();

        $doctor->clinics()->sync($clinicIds);
    }
}
