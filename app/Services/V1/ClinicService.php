<?php

namespace App\Services\V1;

use App\Helpers\Helpers;
use App\Http\Resources\V1\Clinic\ClinicListResource;
use App\Models\V1\Clinic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Business logic and database queries of the Clinics module.
 *
 * Every write operation runs inside DB::transaction()
 * (SKILL.md, Database Transactions). Read-only operations do not.
 */
class ClinicService
{
    /**
     * Columns the clinics list may be sorted by; anything else falls back
     * to `id` so a request value can never control SQL sorting.
     *
     * @var list<string>
     */
    protected array $sortableColumns = ['id', 'uuid', 'name', 'created_at'];

    /**
     * Paginated, sorted clinics list transformed through the List Resource.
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

        $clinics = Clinic::query()
            ->orderBy($sortBy, $sortDirection)
            ->paginate($params['per_page']);

        return ClinicListResource::collection($clinics)->response()->getData(true);
    }

    /**
     * A single clinic by uuid, with its associated doctors loaded for the
     * Show Resource.
     */
    public function show(string $uuid): Clinic
    {
        return Clinic::query()
            ->with('doctors')
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /**
     * Create a clinic.
     */
    public function store(array $data): Clinic
    {
        return DB::transaction(function () use ($data) {
            return Clinic::create($data);
        });
    }

    /**
     * Update a clinic identified by uuid.
     */
    public function update(string $uuid, array $data): Clinic
    {
        return DB::transaction(function () use ($uuid, $data) {
            $clinic = Clinic::query()->where('uuid', $uuid)->firstOrFail();
            $clinic->update($data);

            return $clinic;
        });
    }

    /**
     * Delete a single clinic identified by uuid. The doctor_clinic pivot
     * rows and the clinic's appointments are removed by the FK
     * ON DELETE CASCADE constraints.
     */
    public function destroy(string $uuid): void
    {
        DB::transaction(function () use ($uuid) {
            Clinic::query()->where('uuid', $uuid)->firstOrFail()->delete();
        });
    }

    /**
     * Bulk delete clinics by a collection of uuids.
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

            $existingCount = Clinic::query()->whereIn('uuid', $uuids)->count();

            if (count($uuids) !== $existingCount) {
                throw ValidationException::withMessages([
                    'uuids' => ['One or more of the selected clinics do not exist.'],
                ]);
            }

            Clinic::query()->whereIn('uuid', $uuids)->delete();
        });
    }
}
