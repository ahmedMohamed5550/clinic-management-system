<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Appointment\StoreAppointmentRequest;
use App\Http\Requests\V1\Appointment\UpdateAppointmentRequest;
use App\Http\Resources\V1\Appointment\AppointmentShowResource;
use App\Services\V1\AppointmentService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    protected AppointmentService $AppointmentService;

    public function __construct(AppointmentService $AppointmentService)
    {
        // Per-action permission middleware (references/architecture.md,
        // Roles and Permissions System). Authentication is applied at the
        // module route group level in routes/v1/appointments.php, never here.
        $this->middleware('permission:appointments-list')->only('index');
        $this->middleware('permission:appointments-show')->only('show');
        $this->middleware('permission:appointments-create')->only('store');
        $this->middleware('permission:appointments-update')->only('update');
        $this->middleware('permission:appointments-delete')->only('destroy');
        $this->middleware('permission:appointments-bulk-delete')->only('bulkDelete');

        $this->AppointmentService = $AppointmentService;
    }

    /**
     * List appointments with pagination, sorting, and filtering.
     *
     * @OA\Get(
     *     path="/api/v1/appointments",
     *     operationId="appointmentsIndex",
     *     tags={"Appointments"},
     *     summary="List appointments",
     *     description="Retrieve a paginated, sorted list of patient appointments. Supports the status, doctor_uuid, and clinic_uuid filters. The outer data field keeps Laravel's nested paginator structure (data, links, meta).<br><br>🔒 <b>Required permission:</b> <code>appointments-list</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "appointments-list"},
     *
     *     @OA\Parameter(name="per_page", in="query", required=false, description="Records per page", @OA\Schema(type="integer", example=15)),
     *     @OA\Parameter(name="sortBy", in="query", required=false, description="Column to sort by", @OA\Schema(type="string", enum={"id","uuid","scheduled_at","status","created_at"}, example="id")),
     *     @OA\Parameter(name="sortDirection", in="query", required=false, description="Sort direction", @OA\Schema(type="string", enum={"asc","desc"}, example="desc")),
     *     @OA\Parameter(name="status", in="query", required=false, description="Filter by status", @OA\Schema(type="string", enum={"scheduled","completed","cancelled"})),
     *     @OA\Parameter(name="doctor_uuid", in="query", required=false, description="Only appointments of this doctor", @OA\Schema(type="string", format="uuid")),
     *     @OA\Parameter(name="clinic_uuid", in="query", required=false, description="Only appointments of this clinic", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Appointments retrieved successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Appointments retrieved successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", description="Laravel paginator structure (data, links, meta); each appointment carries uuid, patient_name, patient_phone, scheduled_at, status, created_at")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing appointments-list permission"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        try {
            return $this->apiResponse('Appointments retrieved successfully.', 200, $this->AppointmentService->index($request));
        } catch (\Throwable $e) {
            Log::error('Appointments list failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Create an appointment.
     *
     * @OA\Post(
     *     path="/api/v1/appointments",
     *     operationId="appointmentsStore",
     *     tags={"Appointments"},
     *     summary="Create an appointment",
     *     description="Book an appointment for a patient (identified by manual details, no user account). The doctor must be associated with the clinic (doctor_clinic pivot): a violation answers 422. The status defaults to scheduled when absent.<br><br>🔒 <b>Required permission:</b> <code>appointments-create</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "appointments-create"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"doctor_uuid", "clinic_uuid", "patient_name", "scheduled_at"},
     *
     *             @OA\Property(property="doctor_uuid", type="string", format="uuid", example="01932f5a-1111-7ccc-8eee-2f0a9b1c3d40", description="The doctor uuid (must be associated with the clinic)"),
     *             @OA\Property(property="clinic_uuid", type="string", format="uuid", example="01932f5a-2222-7ccc-8eee-2f0a9b1c3d40", description="The clinic uuid"),
     *             @OA\Property(property="patient_name", type="string", maxLength=255, example="John Doe"),
     *             @OA\Property(property="patient_phone", type="string", nullable=true, maxLength=255, example="+1 555 0100"),
     *             @OA\Property(property="patient_notes", type="string", nullable=true, maxLength=255, example="Annual checkup"),
     *             @OA\Property(property="scheduled_at", type="string", format="date-time", example="2026-12-15 10:00:00"),
     *             @OA\Property(property="status", type="string", nullable=true, enum={"scheduled","completed","cancelled"}, example="scheduled", description="Defaults to scheduled when absent")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Appointments created successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Appointments created successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *
     *                 @OA\Property(property="uuid", type="string", format="uuid"),
     *                 @OA\Property(property="patient_name", type="string"),
     *                 @OA\Property(property="patient_phone", type="string", nullable=true),
     *                 @OA\Property(property="patient_notes", type="string", nullable=true),
     *                 @OA\Property(property="scheduled_at", type="string", format="date-time"),
     *                 @OA\Property(property="status", type="string", enum={"scheduled","completed","cancelled"}),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *
     *                 @OA\Property(
     *                     property="doctor",
     *                     type="object",
     *                     description="The appointment's doctor",
     *
     *                     @OA\Property(property="uuid", type="string", format="uuid"),
     *                     @OA\Property(property="name", type="string"),
     *                     @OA\Property(property="specialty", type="string", nullable=true)
     *                 ),
     *
     *                 @OA\Property(
     *                     property="clinic",
     *                     type="object",
     *                     description="The appointment's clinic",
     *
     *                     @OA\Property(property="uuid", type="string", format="uuid"),
     *                     @OA\Property(property="name", type="string")
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing appointments-create permission"),
     *     @OA\Response(response=422, description="Validation failed (rules, unknown doctor/clinic uuid, or doctor not associated with the clinic)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        try {
            $appointment = $this->AppointmentService->store($request->validated());

            return $this->apiResponse('Appointments created successfully.', 200, AppointmentShowResource::make($appointment->load(['doctor', 'clinic']))->resolve());
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Appointment creation failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Show an appointment.
     *
     * @OA\Get(
     *     path="/api/v1/appointments/{uuid}",
     *     operationId="appointmentsShow",
     *     tags={"Appointments"},
     *     summary="Show an appointment",
     *     description="Retrieve a single appointment by uuid, including its doctor (uuid, name, specialty) and clinic (uuid, name).<br><br>🔒 <b>Required permission:</b> <code>appointments-show</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "appointments-show"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The appointment uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Appointments retrieved successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Appointments retrieved successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *
     *                 @OA\Property(property="uuid", type="string", format="uuid"),
     *                 @OA\Property(property="patient_name", type="string"),
     *                 @OA\Property(property="patient_phone", type="string", nullable=true),
     *                 @OA\Property(property="patient_notes", type="string", nullable=true),
     *                 @OA\Property(property="scheduled_at", type="string", format="date-time"),
     *                 @OA\Property(property="status", type="string", enum={"scheduled","completed","cancelled"}),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *
     *                 @OA\Property(
     *                     property="doctor",
     *                     type="object",
     *                     description="The appointment's doctor",
     *
     *                     @OA\Property(property="uuid", type="string", format="uuid"),
     *                     @OA\Property(property="name", type="string"),
     *                     @OA\Property(property="specialty", type="string", nullable=true)
     *                 ),
     *
     *                 @OA\Property(
     *                     property="clinic",
     *                     type="object",
     *                     description="The appointment's clinic",
     *
     *                     @OA\Property(property="uuid", type="string", format="uuid"),
     *                     @OA\Property(property="name", type="string")
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing appointments-show permission"),
     *     @OA\Response(response=404, description="Appointment not found"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function show(string $uuid): JsonResponse
    {
        try {
            $appointment = $this->AppointmentService->show($uuid);

            return $this->apiResponse('Appointments retrieved successfully.', 200, AppointmentShowResource::make($appointment)->resolve());
        } catch (ModelNotFoundException $e) {
            Log::info('Appointment not found.', ['uuid' => $uuid]);

            return $this->apiResponse('Appointment not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Appointment show failed: '.$e->getMessage(), ['uuid' => $uuid]);

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Update an appointment.
     *
     * @OA\Put(
     *     path="/api/v1/appointments/{uuid}",
     *     operationId="appointmentsUpdate",
     *     tags={"Appointments"},
     *     summary="Update an appointment",
     *     description="Update an appointment identified by uuid. Every field is optional: only the fields present in the payload are updated. When doctor_uuid or clinic_uuid is present, the doctor/clinic association is re-validated using the effective pair (the provided value or the record's current other side) — a violation answers 422 and nothing changes.<br><br>🔒 <b>Required permission:</b> <code>appointments-update</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "appointments-update"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The appointment uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="doctor_uuid", type="string", format="uuid", example="01932f5a-1111-7ccc-8eee-2f0a9b1c3d40", description="When present, moves the appointment to this doctor (must be associated with the effective clinic)"),
     *             @OA\Property(property="clinic_uuid", type="string", format="uuid", example="01932f5a-2222-7ccc-8eee-2f0a9b1c3d40", description="When present, moves the appointment to this clinic (its doctor must be the effective doctor or associated with it)"),
     *             @OA\Property(property="patient_name", type="string", maxLength=255, example="John Doe"),
     *             @OA\Property(property="patient_phone", type="string", nullable=true, maxLength=255, example="+1 555 0100"),
     *             @OA\Property(property="patient_notes", type="string", nullable=true, maxLength=255, example="Rescheduled to the morning"),
     *             @OA\Property(property="scheduled_at", type="string", format="date-time", example="2026-12-16 09:30:00"),
     *             @OA\Property(property="status", type="string", nullable=true, enum={"scheduled","completed","cancelled"}, example="completed")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Appointments updated successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Appointments updated successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *
     *                 @OA\Property(property="uuid", type="string", format="uuid"),
     *                 @OA\Property(property="patient_name", type="string"),
     *                 @OA\Property(property="patient_phone", type="string", nullable=true),
     *                 @OA\Property(property="patient_notes", type="string", nullable=true),
     *                 @OA\Property(property="scheduled_at", type="string", format="date-time"),
     *                 @OA\Property(property="status", type="string", enum={"scheduled","completed","cancelled"}),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *
     *                 @OA\Property(
     *                     property="doctor",
     *                     type="object",
     *                     description="The appointment's doctor",
     *
     *                     @OA\Property(property="uuid", type="string", format="uuid"),
     *                     @OA\Property(property="name", type="string"),
     *                     @OA\Property(property="specialty", type="string", nullable=true)
     *                 ),
     *
     *                 @OA\Property(
     *                     property="clinic",
     *                     type="object",
     *                     description="The appointment's clinic",
     *
     *                     @OA\Property(property="uuid", type="string", format="uuid"),
     *                     @OA\Property(property="name", type="string")
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing appointments-update permission"),
     *     @OA\Response(response=404, description="Appointment not found"),
     *     @OA\Response(response=422, description="Validation failed (rules or the effective doctor/clinic pair is not associated)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function update(UpdateAppointmentRequest $request, string $uuid): JsonResponse
    {
        try {
            $appointment = $this->AppointmentService->update($uuid, $request->validated());

            return $this->apiResponse('Appointments updated successfully.', 200, AppointmentShowResource::make($appointment->load(['doctor', 'clinic']))->resolve());
        } catch (ValidationException $e) {
            throw $e;
        } catch (ModelNotFoundException $e) {
            Log::info('Appointment not found.', ['uuid' => $uuid]);

            return $this->apiResponse('Appointment not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Appointment update failed: '.$e->getMessage(), ['uuid' => $uuid]);

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Delete an appointment.
     *
     * @OA\Delete(
     *     path="/api/v1/appointments/{uuid}",
     *     operationId="appointmentsDestroy",
     *     tags={"Appointments"},
     *     summary="Delete an appointment",
     *     description="Delete a single appointment identified by uuid.<br><br>🔒 <b>Required permission:</b> <code>appointments-delete</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "appointments-delete"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The appointment uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Appointments deleted successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Appointments deleted successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", example={})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing appointments-delete permission"),
     *     @OA\Response(response=404, description="Appointment not found"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function destroy(string $uuid): JsonResponse
    {
        try {
            $this->AppointmentService->destroy($uuid);

            return $this->apiResponse('Appointments deleted successfully.', 200, []);
        } catch (ModelNotFoundException $e) {
            Log::info('Appointment not found.', ['uuid' => $uuid]);

            return $this->apiResponse('Appointment not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Appointment deletion failed: '.$e->getMessage(), ['uuid' => $uuid]);

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Bulk delete appointments.
     *
     * @OA\Delete(
     *     path="/api/v1/appointments/bulk-delete",
     *     operationId="appointmentsBulkDelete",
     *     tags={"Appointments"},
     *     summary="Bulk delete appointments",
     *     description="Delete multiple appointments by a collection of uuids. The operation is all-or-nothing: when any uuid does not exist, the entire operation fails with 422 and nothing is deleted.<br><br>🔒 <b>Required permission:</b> <code>appointments-bulk-delete</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "appointments-bulk-delete"},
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
     *                 description="The appointment uuids to delete",
     *
     *                 @OA\Items(type="string", format="uuid")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Appointments deleted successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Appointments deleted successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", example={})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing appointments-bulk-delete permission"),
     *     @OA\Response(response=422, description="Validation failed (empty list or one or more uuids do not exist — nothing is deleted)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function bulkDelete(Request $request): JsonResponse
    {
        try {
            $this->AppointmentService->bulkDelete((array) $request->input('uuids', []));

            return $this->apiResponse('Appointments deleted successfully.', 200, []);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Appointments bulk delete failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }
}
