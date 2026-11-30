<?php

namespace App\Http\Controllers\V1;

use App\Http\Requests\V1\Doctor\StoreDoctorRequest;
use App\Http\Requests\V1\Doctor\UpdateDoctorRequest;
use App\Http\Resources\V1\Doctor\DoctorShowResource;
use App\Http\Controllers\Controller;
use App\Services\V1\DoctorService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class DoctorController extends Controller
{
    protected DoctorService $DoctorService;

    public function __construct(DoctorService $DoctorService)
    {
        // Per-action permission middleware (references/architecture.md,
        // Roles and Permissions System). Authentication is applied at the
        // module route group level in routes/v1/doctors.php, never here.
        $this->middleware('permission:doctors-list')->only('index');
        $this->middleware('permission:doctors-show')->only('show');
        $this->middleware('permission:doctors-create')->only('store');
        $this->middleware('permission:doctors-update')->only('update');
        $this->middleware('permission:doctors-delete')->only('destroy');
        $this->middleware('permission:doctors-bulk-delete')->only('bulkDelete');

        $this->DoctorService = $DoctorService;
    }

    /**
     * List doctors with pagination, sorting, and filtering.
     *
     * @OA\Get(
     *     path="/api/v1/doctors",
     *     operationId="doctorsIndex",
     *     tags={"Doctors"},
     *     summary="List doctors",
     *     description="Retrieve a paginated, sorted list of doctors. Supports the clinic_uuid filter: when present, only doctors associated with that clinic (doctor_clinic pivot) are returned. The outer data field keeps Laravel's nested paginator structure (data, links, meta).<br><br>🔒 <b>Required permission:</b> <code>doctors-list</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "doctors-list"},
     *
     *     @OA\Parameter(name="per_page", in="query", required=false, description="Records per page", @OA\Schema(type="integer", example=15)),
     *     @OA\Parameter(name="sortBy", in="query", required=false, description="Column to sort by", @OA\Schema(type="string", enum={"id","uuid","name","created_at"}, example="id")),
     *     @OA\Parameter(name="sortDirection", in="query", required=false, description="Sort direction", @OA\Schema(type="string", enum={"asc","desc"}, example="desc")),
     *     @OA\Parameter(name="clinic_uuid", in="query", required=false, description="Only doctors associated with this clinic uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Doctors retrieved successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Doctors retrieved successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", description="Laravel paginator structure (data, links, meta); each doctor carries uuid, name, specialty, phone, email, created_at")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing doctors-list permission"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        try {
            return $this->apiResponse('Doctors retrieved successfully.', 200, $this->DoctorService->index($request));
        } catch (\Throwable $e) {
            Log::error('Doctors list failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Create a doctor.
     *
     * @OA\Post(
     *     path="/api/v1/doctors",
     *     operationId="doctorsStore",
     *     tags={"Doctors"},
     *     summary="Create a doctor",
     *     description="Create a new doctor and associate it with the given clinics (doctor_clinic pivot) inside one transaction.<br><br>🔒 <b>Required permission:</b> <code>doctors-create</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "doctors-create"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name", "clinic_uuids"},
     *
     *             @OA\Property(property="name", type="string", maxLength=255, example="Dr. Jane Doe"),
     *             @OA\Property(property="specialty", type="string", nullable=true, maxLength=255, example="Cardiology"),
     *             @OA\Property(property="phone", type="string", nullable=true, maxLength=255, example="+1 555 0100"),
     *             @OA\Property(property="email", type="string", nullable=true, format="email", maxLength=255, example="jane.doe@clinics.test"),
     *
     *             @OA\Property(
     *                 property="clinic_uuids",
     *                 type="array",
     *                 description="The clinic uuids the doctor is associated with (at least one)",
     *
     *                 @OA\Items(type="string", format="uuid")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Doctors created successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Doctors created successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *
     *                 @OA\Property(property="uuid", type="string", format="uuid"),
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="specialty", type="string", nullable=true),
     *                 @OA\Property(property="phone", type="string", nullable=true),
     *                 @OA\Property(property="email", type="string", nullable=true),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *
     *                 @OA\Property(
     *                     property="clinics",
     *                     type="array",
     *                     description="The doctor's associated clinics",
     *
     *                     @OA\Items(
     *
     *                         @OA\Property(property="uuid", type="string", format="uuid"),
     *                         @OA\Property(property="name", type="string")
     *                     )
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing doctors-create permission"),
     *     @OA\Response(response=422, description="Validation failed (rules or an unknown clinic uuid)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function store(StoreDoctorRequest $request): JsonResponse
    {
        try {
            $doctor = $this->DoctorService->store($request->validated());

            return $this->apiResponse('Doctors created successfully.', 200, DoctorShowResource::make($doctor->load('clinics'))->resolve());
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Doctor creation failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Show a doctor.
     *
     * @OA\Get(
     *     path="/api/v1/doctors/{uuid}",
     *     operationId="doctorsShow",
     *     tags={"Doctors"},
     *     summary="Show a doctor",
     *     description="Retrieve a single doctor by uuid, including the associated clinics (uuid, name).<br><br>🔒 <b>Required permission:</b> <code>doctors-show</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "doctors-show"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The doctor uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Doctors retrieved successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Doctors retrieved successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *
     *                 @OA\Property(property="uuid", type="string", format="uuid"),
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="specialty", type="string", nullable=true),
     *                 @OA\Property(property="phone", type="string", nullable=true),
     *                 @OA\Property(property="email", type="string", nullable=true),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *
     *                 @OA\Property(
     *                     property="clinics",
     *                     type="array",
     *                     description="The doctor's associated clinics",
     *
     *                     @OA\Items(
     *
     *                         @OA\Property(property="uuid", type="string", format="uuid"),
     *                         @OA\Property(property="name", type="string")
     *                     )
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing doctors-show permission"),
     *     @OA\Response(response=404, description="Doctor not found"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function show(string $uuid): JsonResponse
    {
        try {
            $doctor = $this->DoctorService->show($uuid);

            return $this->apiResponse('Doctors retrieved successfully.', 200, DoctorShowResource::make($doctor)->resolve());
        } catch (ModelNotFoundException $e) {
            Log::info('Doctor not found.', ['uuid' => $uuid]);

            return $this->apiResponse('Doctor not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Doctor show failed: '.$e->getMessage(), ['uuid' => $uuid]);

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Update a doctor.
     *
     * @OA\Put(
     *     path="/api/v1/doctors/{uuid}",
     *     operationId="doctorsUpdate",
     *     tags={"Doctors"},
     *     summary="Update a doctor",
     *     description="Update a doctor identified by uuid. Every field is optional: only the fields present in the payload are updated. When clinic_uuids is present, the doctor's clinic associations are re-synced inside the update transaction; when it is absent, the current associations are kept.<br><br>🔒 <b>Required permission:</b> <code>doctors-update</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "doctors-update"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The doctor uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="name", type="string", maxLength=255, example="Dr. Jane Doe"),
     *             @OA\Property(property="specialty", type="string", nullable=true, maxLength=255, example="Neurology"),
     *             @OA\Property(property="phone", type="string", nullable=true, maxLength=255, example="+1 555 0199"),
     *             @OA\Property(property="email", type="string", nullable=true, format="email", maxLength=255, example="jane.doe@clinics.test"),
     *
     *             @OA\Property(
     *                 property="clinic_uuids",
     *                 type="array",
     *                 description="When present, replaces the doctor's clinic associations (at least one)",
     *
     *                 @OA\Items(type="string", format="uuid")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Doctors updated successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Doctors updated successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *
     *                 @OA\Property(property="uuid", type="string", format="uuid"),
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="specialty", type="string", nullable=true),
     *                 @OA\Property(property="phone", type="string", nullable=true),
     *                 @OA\Property(property="email", type="string", nullable=true),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *
     *                 @OA\Property(
     *                     property="clinics",
     *                     type="array",
     *                     description="The doctor's associated clinics",
     *
     *                     @OA\Items(
     *
     *                         @OA\Property(property="uuid", type="string", format="uuid"),
     *                         @OA\Property(property="name", type="string")
     *                     )
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing doctors-update permission"),
     *     @OA\Response(response=404, description="Doctor not found"),
     *     @OA\Response(response=422, description="Validation failed (rules or an unknown clinic uuid)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function update(UpdateDoctorRequest $request, string $uuid): JsonResponse
    {
        try {
            $doctor = $this->DoctorService->update($uuid, $request->validated());

            return $this->apiResponse('Doctors updated successfully.', 200, DoctorShowResource::make($doctor->load('clinics'))->resolve());
        } catch (ValidationException $e) {
            throw $e;
        } catch (ModelNotFoundException $e) {
            Log::info('Doctor not found.', ['uuid' => $uuid]);

            return $this->apiResponse('Doctor not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Doctor update failed: '.$e->getMessage(), ['uuid' => $uuid]);

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Delete a doctor.
     *
     * @OA\Delete(
     *     path="/api/v1/doctors/{uuid}",
     *     operationId="doctorsDestroy",
     *     tags={"Doctors"},
     *     summary="Delete a doctor",
     *     description="Delete a single doctor identified by uuid. Its doctor_clinic pivot rows and its appointments are removed by the database ON DELETE CASCADE constraints.<br><br>🔒 <b>Required permission:</b> <code>doctors-delete</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "doctors-delete"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The doctor uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Doctors deleted successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Doctors deleted successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", example={})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing doctors-delete permission"),
     *     @OA\Response(response=404, description="Doctor not found"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function destroy(string $uuid): JsonResponse
    {
        try {
            $this->DoctorService->destroy($uuid);

            return $this->apiResponse('Doctors deleted successfully.', 200, []);
        } catch (ModelNotFoundException $e) {
            Log::info('Doctor not found.', ['uuid' => $uuid]);

            return $this->apiResponse('Doctor not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Doctor deletion failed: '.$e->getMessage(), ['uuid' => $uuid]);

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Bulk delete doctors.
     *
     * @OA\Delete(
     *     path="/api/v1/doctors/bulk-delete",
     *     operationId="doctorsBulkDelete",
     *     tags={"Doctors"},
     *     summary="Bulk delete doctors",
     *     description="Delete multiple doctors by a collection of uuids. The operation is all-or-nothing: when any uuid does not exist, the entire operation fails with 422 and nothing is deleted. Deleting doctors cascades to their doctor_clinic pivot rows and appointments.<br><br>🔒 <b>Required permission:</b> <code>doctors-bulk-delete</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "doctors-bulk-delete"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"uuids"},
     *
     *             @OA\Property(
     *                 property="uuids",
     *                 type="array",
     *                 description="The doctor uuids to delete",
     *
     *                 @OA\Items(type="string", format="uuid")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Doctors deleted successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Doctors deleted successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", example={})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing doctors-bulk-delete permission"),
     *     @OA\Response(response=422, description="Validation failed (empty list or one or more uuids do not exist — nothing is deleted)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function bulkDelete(Request $request): JsonResponse
    {
        try {
            $this->DoctorService->bulkDelete((array) $request->input('uuids', []));

            return $this->apiResponse('Doctors deleted successfully.', 200, []);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Doctors bulk delete failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }
}
