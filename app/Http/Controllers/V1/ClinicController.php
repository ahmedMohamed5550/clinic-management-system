<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Clinic\StoreClinicRequest;
use App\Http\Requests\V1\Clinic\UpdateClinicRequest;
use App\Http\Resources\V1\Clinic\ClinicShowResource;
use App\Services\V1\ClinicService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ClinicController extends Controller
{
    protected ClinicService $ClinicService;

    public function __construct(ClinicService $ClinicService)
    {
        // Per-action permission middleware (references/architecture.md,
        // Roles and Permissions System). Authentication is applied at the
        // module route group level in routes/v1/clinics.php, never here.
        $this->middleware('permission:clinics-list')->only('index');
        $this->middleware('permission:clinics-show')->only('show');
        $this->middleware('permission:clinics-create')->only('store');
        $this->middleware('permission:clinics-update')->only('update');
        $this->middleware('permission:clinics-delete')->only('destroy');
        $this->middleware('permission:clinics-bulk-delete')->only('bulkDelete');

        $this->ClinicService = $ClinicService;
    }

    /**
     * List clinics with pagination and sorting.
     *
     * @OA\Get(
     *     path="/api/v1/clinics",
     *     operationId="clinicsIndex",
     *     tags={"Clinics"},
     *     summary="List clinics",
     *     description="Retrieve a paginated, sorted list of clinics. The outer data field keeps Laravel's nested paginator structure (data, links, meta).<br><br>🔒 <b>Required permission:</b> <code>clinics-list</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "clinics-list"},
     *
     *     @OA\Parameter(name="per_page", in="query", required=false, description="Records per page", @OA\Schema(type="integer", example=15)),
     *     @OA\Parameter(name="sortBy", in="query", required=false, description="Column to sort by", @OA\Schema(type="string", enum={"id","uuid","name","created_at"}, example="id")),
     *     @OA\Parameter(name="sortDirection", in="query", required=false, description="Sort direction", @OA\Schema(type="string", enum={"asc","desc"}, example="desc")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Clinics retrieved successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Clinics retrieved successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", description="Laravel paginator structure (data, links, meta); each clinic carries uuid, name, address, phone, email, created_at")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing clinics-list permission"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        try {
            return $this->apiResponse('Clinics retrieved successfully.', 200, $this->ClinicService->index($request));
        } catch (\Throwable $e) {
            Log::error('Clinics list failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Create a clinic.
     *
     * @OA\Post(
     *     path="/api/v1/clinics",
     *     operationId="clinicsStore",
     *     tags={"Clinics"},
     *     summary="Create a clinic",
     *     description="Create a new clinic.<br><br>🔒 <b>Required permission:</b> <code>clinics-create</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "clinics-create"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name"},
     *
     *             @OA\Property(property="name", type="string", maxLength=255, example="Central Clinic"),
     *             @OA\Property(property="address", type="string", nullable=true, maxLength=255, example="123 Main Street"),
     *             @OA\Property(property="phone", type="string", nullable=true, maxLength=255, example="+1 555 0100"),
     *             @OA\Property(property="email", type="string", nullable=true, format="email", maxLength=255, example="info@central.test")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Clinics created successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Clinics created successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *
     *                 @OA\Property(property="uuid", type="string", format="uuid"),
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="address", type="string", nullable=true),
     *                 @OA\Property(property="phone", type="string", nullable=true),
     *                 @OA\Property(property="email", type="string", nullable=true),
     *                 @OA\Property(property="created_at", type="string", format="date-time")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing clinics-create permission"),
     *     @OA\Response(response=422, description="Validation failed"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function store(StoreClinicRequest $request): JsonResponse
    {
        try {
            $clinic = $this->ClinicService->store($request->validated());

            return $this->apiResponse('Clinics created successfully.', 200, ClinicShowResource::make($clinic)->resolve());
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Clinic creation failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Show a clinic.
     *
     * @OA\Get(
     *     path="/api/v1/clinics/{uuid}",
     *     operationId="clinicsShow",
     *     tags={"Clinics"},
     *     summary="Show a clinic",
     *     description="Retrieve a single clinic by uuid, including its associated doctors (uuid, name, specialty).<br><br>🔒 <b>Required permission:</b> <code>clinics-show</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "clinics-show"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The clinic uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Clinics retrieved successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Clinics retrieved successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *
     *                 @OA\Property(property="uuid", type="string", format="uuid"),
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="address", type="string", nullable=true),
     *                 @OA\Property(property="phone", type="string", nullable=true),
     *                 @OA\Property(property="email", type="string", nullable=true),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *
     *                 @OA\Property(
     *                     property="doctors",
     *                     type="array",
     *                     description="The clinic's associated doctors",
     *
     *                     @OA\Items(
     *
     *                         @OA\Property(property="uuid", type="string", format="uuid"),
     *                         @OA\Property(property="name", type="string"),
     *                         @OA\Property(property="specialty", type="string", nullable=true)
     *                     )
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing clinics-show permission"),
     *     @OA\Response(response=404, description="Clinic not found"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function show(string $uuid): JsonResponse
    {
        try {
            $clinic = $this->ClinicService->show($uuid);

            return $this->apiResponse('Clinics retrieved successfully.', 200, ClinicShowResource::make($clinic)->resolve());
        } catch (ModelNotFoundException $e) {
            Log::info('Clinic not found.', ['uuid' => $uuid]);

            return $this->apiResponse('Clinic not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Clinic show failed: '.$e->getMessage(), ['uuid' => $uuid]);

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Update a clinic.
     *
     * @OA\Put(
     *     path="/api/v1/clinics/{uuid}",
     *     operationId="clinicsUpdate",
     *     tags={"Clinics"},
     *     summary="Update a clinic",
     *     description="Update a clinic identified by uuid. Every field is optional: only the fields present in the payload are updated.<br><br>🔒 <b>Required permission:</b> <code>clinics-update</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "clinics-update"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The clinic uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="name", type="string", maxLength=255, example="Central Clinic Renamed"),
     *             @OA\Property(property="address", type="string", nullable=true, maxLength=255, example="45 New Avenue"),
     *             @OA\Property(property="phone", type="string", nullable=true, maxLength=255, example="+1 555 0199"),
     *             @OA\Property(property="email", type="string", nullable=true, format="email", maxLength=255, example="contact@central.test")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Clinics updated successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Clinics updated successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *
     *                 @OA\Property(property="uuid", type="string", format="uuid"),
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="address", type="string", nullable=true),
     *                 @OA\Property(property="phone", type="string", nullable=true),
     *                 @OA\Property(property="email", type="string", nullable=true),
     *                 @OA\Property(property="created_at", type="string", format="date-time")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing clinics-update permission"),
     *     @OA\Response(response=404, description="Clinic not found"),
     *     @OA\Response(response=422, description="Validation failed"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function update(UpdateClinicRequest $request, string $uuid): JsonResponse
    {
        try {
            $clinic = $this->ClinicService->update($uuid, $request->validated());

            return $this->apiResponse('Clinics updated successfully.', 200, ClinicShowResource::make($clinic)->resolve());
        } catch (ValidationException $e) {
            throw $e;
        } catch (ModelNotFoundException $e) {
            Log::info('Clinic not found.', ['uuid' => $uuid]);

            return $this->apiResponse('Clinic not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Clinic update failed: '.$e->getMessage(), ['uuid' => $uuid]);

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Delete a clinic.
     *
     * @OA\Delete(
     *     path="/api/v1/clinics/{uuid}",
     *     operationId="clinicsDestroy",
     *     tags={"Clinics"},
     *     summary="Delete a clinic",
     *     description="Delete a single clinic identified by uuid. Its doctor_clinic pivot rows and its appointments are removed by the database ON DELETE CASCADE constraints.<br><br>🔒 <b>Required permission:</b> <code>clinics-delete</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "clinics-delete"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The clinic uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Clinics deleted successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Clinics deleted successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", example={})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing clinics-delete permission"),
     *     @OA\Response(response=404, description="Clinic not found"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function destroy(string $uuid): JsonResponse
    {
        try {
            $this->ClinicService->destroy($uuid);

            return $this->apiResponse('Clinics deleted successfully.', 200, []);
        } catch (ModelNotFoundException $e) {
            Log::info('Clinic not found.', ['uuid' => $uuid]);

            return $this->apiResponse('Clinic not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Clinic deletion failed: '.$e->getMessage(), ['uuid' => $uuid]);

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Bulk delete clinics.
     *
     * @OA\Delete(
     *     path="/api/v1/clinics/bulk-delete",
     *     operationId="clinicsBulkDelete",
     *     tags={"Clinics"},
     *     summary="Bulk delete clinics",
     *     description="Delete multiple clinics by a collection of uuids. The operation is all-or-nothing: when any uuid does not exist, the entire operation fails with 422 and nothing is deleted. Deleting clinics cascades to their doctor_clinic pivot rows and appointments.<br><br>🔒 <b>Required permission:</b> <code>clinics-bulk-delete</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "clinics-bulk-delete"},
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
     *                 description="The clinic uuids to delete",
     *
     *                 @OA\Items(type="string", format="uuid")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Clinics deleted successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Clinics deleted successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", example={})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing clinics-bulk-delete permission"),
     *     @OA\Response(response=422, description="Validation failed (empty list or one or more uuids do not exist — nothing is deleted)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function bulkDelete(Request $request): JsonResponse
    {
        try {
            $this->ClinicService->bulkDelete((array) $request->input('uuids', []));

            return $this->apiResponse('Clinics deleted successfully.', 200, []);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Clinics bulk delete failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }
}
