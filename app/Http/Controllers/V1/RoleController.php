<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Role\AssignPermissionsRequest;
use App\Http\Requests\V1\Role\AssignRoleUsersRequest;
use App\Http\Requests\V1\Role\RemovePermissionsRequest;
use App\Http\Requests\V1\Role\RemoveRoleUsersRequest;
use App\Http\Requests\V1\Role\StoreRoleRequest;
use App\Http\Requests\V1\Role\UpdateRoleRequest;
use App\Http\Resources\V1\Permission\PermissionListResource;
use App\Http\Resources\V1\Role\RoleListResource;
use App\Http\Resources\V1\Role\RoleShowResource;
use App\Services\V1\Role\RoleService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Role and Permission Management module controller. Authentication is
 * applied at the module route group level (routes/v1/roles.php); this
 * constructor registers only the per-action permission middleware
 * (references/architecture.md, Service Injection in Controllers and Roles
 * and Permissions System).
 */
class RoleController extends Controller
{
    protected RoleService $RoleService;

    public function __construct(RoleService $RoleService)
    {
        $this->RoleService = $RoleService;

        $this->middleware('permission:roles-list')->only('index');
        $this->middleware('permission:roles-show')->only('show');
        $this->middleware('permission:roles-create')->only('store');
        $this->middleware('permission:roles-update')->only('update');
        $this->middleware('permission:roles-delete')->only('destroy');
        $this->middleware('permission:roles-bulk-delete')->only('bulkDelete');
        $this->middleware('permission:permissions-list')->only('permissions');
        $this->middleware('permission:roles-assign-permissions')->only('assignPermissions');
        $this->middleware('permission:roles-remove-permissions')->only('removePermissions');
        $this->middleware('permission:roles-assign-users')->only('assignToUsers');
        $this->middleware('permission:roles-remove-users')->only('removeFromUsers');
    }

    /**
     * List roles (paginated and sorted).
     *
     * @OA\Get(
     *     path="/api/v1/roles",
     *     operationId="rolesIndex",
     *     tags={"Roles"},
     *     summary="List roles",
     *     description="Return a paginated, sorted list of roles.<br><br>🔒 <b>Required permission:</b> <code>roles-list</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "roles-list"},
     *
     *     @OA\Parameter(name="per_page", in="query", required=false, description="Records per page (default from the approved Helpers pagination)", @OA\Schema(type="integer", example=15)),
     *     @OA\Parameter(name="sortBy", in="query", required=false, description="Sort column (allowed: id, uuid, name, created_at; default id)", @OA\Schema(type="string", example="name")),
     *     @OA\Parameter(name="sortDirection", in="query", required=false, description="Sort direction (asc or desc; default desc)", @OA\Schema(type="string", enum={"asc", "desc"}, example="desc")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Roles retrieved successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Roles retrieved successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", description="Laravel paginator structure: data, links, meta", example={"data": {{"uuid": "0c221a30-8f21-4a2f-9d3d-3a3ec48f1f01", "name": "Admin"}}, "links": {}, "meta": {}})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing roles-list permission"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $items = $this->RoleService->index($request);

            return $this->apiResponse(
                'Roles retrieved successfully.',
                200,
                RoleListResource::collection($items)->response()->getData(true)
            );
        } catch (\Throwable $e) {
            Log::error('Role list failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Create a role.
     *
     * @OA\Post(
     *     path="/api/v1/roles",
     *     operationId="rolesStore",
     *     tags={"Roles"},
     *     summary="Create a role",
     *     description="Create a new role on the api guard. Role names must be unique.<br><br>🔒 <b>Required permission:</b> <code>roles-create</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "roles-create"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name"},
     *
     *             @OA\Property(property="name", type="string", maxLength=255, example="Doctor")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Roles created successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Roles created successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", ref="#/components/schemas/RoleShow")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing roles-create permission"),
     *     @OA\Response(response=422, description="Validation failed (missing name or duplicate role name)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function store(StoreRoleRequest $request): JsonResponse
    {
        try {
            $role = $this->RoleService->store($request->validated());

            return $this->apiResponse('Roles created successfully.', 200, RoleShowResource::make($role)->resolve());
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Role creation failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * List available permissions (paginated and sorted).
     *
     * @OA\Get(
     *     path="/api/v1/roles/permissions",
     *     operationId="rolesPermissionsList",
     *     tags={"Roles"},
     *     summary="List available permissions",
     *     description="Return a paginated, sorted list of every permission available for role assignment.<br><br>🔒 <b>Required permission:</b> <code>permissions-list</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "permissions-list"},
     *
     *     @OA\Parameter(name="per_page", in="query", required=false, description="Records per page (default from the approved Helpers pagination)", @OA\Schema(type="integer", example=15)),
     *     @OA\Parameter(name="sortBy", in="query", required=false, description="Sort column (allowed: id, uuid, name; default id)", @OA\Schema(type="string", example="name")),
     *     @OA\Parameter(name="sortDirection", in="query", required=false, description="Sort direction (asc or desc; default desc)", @OA\Schema(type="string", enum={"asc", "desc"}, example="asc")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Permissions retrieved successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Permissions retrieved successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", description="Laravel paginator structure: data, links, meta", example={"data": {{"uuid": "9b76e738-13ef-4b1e-8a44-4d25f5c33f02", "name": "roles-list"}}, "links": {}, "meta": {}})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing permissions-list permission"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function permissions(Request $request): JsonResponse
    {
        try {
            $items = $this->RoleService->permissions($request);

            return $this->apiResponse(
                'Permissions retrieved successfully.',
                200,
                PermissionListResource::collection($items)->response()->getData(true)
            );
        } catch (\Throwable $e) {
            Log::error('Permission list failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Bulk delete roles.
     *
     * @OA\Delete(
     *     path="/api/v1/roles/bulk-delete",
     *     operationId="rolesBulkDelete",
     *     tags={"Roles"},
     *     summary="Bulk delete roles",
     *     description="Delete all roles whose uuids are provided. The operation is all-or-nothing: every uuid must exist (the Admin role is always rejected), otherwise nothing is deleted.<br><br>🔒 <b>Required permission:</b> <code>roles-bulk-delete</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "roles-bulk-delete"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"uuids"},
     *
     *             @OA\Property(property="uuids", type="array", minItems=1, description="The uuids of the roles to delete", @OA\Items(type="string", format="uuid", example="3d1f4c52-9a0e-4f4c-8b7a-2f65c1e9a03"))
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Roles deleted successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Roles deleted successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", example={})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing roles-bulk-delete permission"),
     *     @OA\Response(response=422, description="Validation failure — a uuid was not found or the Admin role was included; nothing was deleted"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function bulkDelete(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'uuids' => ['required', 'array', 'min:1'],
                'uuids.*' => ['required', 'uuid'],
            ]);

            $this->RoleService->bulkDelete($request->input('uuids'));

            return $this->apiResponse('Roles deleted successfully.', 200, []);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Role bulk delete failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Show a role with its permissions.
     *
     * @OA\Get(
     *     path="/api/v1/roles/{uuid}",
     *     operationId="rolesShow",
     *     tags={"Roles"},
     *     summary="Show a role",
     *     description="Return a single role with the permissions assigned to it.<br><br>🔒 <b>Required permission:</b> <code>roles-show</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "roles-show"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The role uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Roles retrieved successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Roles retrieved successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", ref="#/components/schemas/RoleShow")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing roles-show permission"),
     *     @OA\Response(response=404, description="No role exists for the uuid"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function show(Request $request, string $uuid): JsonResponse
    {
        try {
            $role = $this->RoleService->show($uuid);

            return $this->apiResponse('Roles retrieved successfully.', 200, RoleShowResource::make($role)->resolve());
        } catch (ModelNotFoundException) {
            return $this->apiResponse('The requested resource was not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Role retrieval failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Update a role.
     *
     * @OA\Put(
     *     path="/api/v1/roles/{uuid}",
     *     operationId="rolesUpdate",
     *     tags={"Roles"},
     *     summary="Update a role",
     *     description="Rename a role. Role names must stay unique. The Admin role cannot be modified.<br><br>🔒 <b>Required permission:</b> <code>roles-update</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "roles-update"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The role uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name"},
     *
     *             @OA\Property(property="name", type="string", maxLength=255, example="Head Doctor")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Roles updated successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Roles updated successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", ref="#/components/schemas/RoleShow")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing roles-update permission"),
     *     @OA\Response(response=404, description="No role exists for the uuid"),
     *     @OA\Response(response=422, description="Validation failed (missing/duplicate name, or the Admin role cannot be modified)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function update(UpdateRoleRequest $request, string $uuid): JsonResponse
    {
        try {
            $role = $this->RoleService->update($uuid, $request->validated());

            return $this->apiResponse('Roles updated successfully.', 200, RoleShowResource::make($role)->resolve());
        } catch (ValidationException $e) {
            throw $e;
        } catch (ModelNotFoundException) {
            return $this->apiResponse('The requested resource was not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Role update failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Delete a role.
     *
     * @OA\Delete(
     *     path="/api/v1/roles/{uuid}",
     *     operationId="rolesDestroy",
     *     tags={"Roles"},
     *     summary="Delete a role",
     *     description="Delete a single role by uuid. The Admin role cannot be deleted; the role's user and permission assignments are removed with it (cascade).<br><br>🔒 <b>Required permission:</b> <code>roles-delete</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "roles-delete"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The role uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Roles deleted successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Roles deleted successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", example={})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing roles-delete permission"),
     *     @OA\Response(response=404, description="No role exists for the uuid"),
     *     @OA\Response(response=422, description="The Admin role cannot be deleted"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function destroy(Request $request, string $uuid): JsonResponse
    {
        try {
            $this->RoleService->destroy($uuid);

            return $this->apiResponse('Roles deleted successfully.', 200, []);
        } catch (ValidationException $e) {
            throw $e;
        } catch (ModelNotFoundException) {
            return $this->apiResponse('The requested resource was not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Role deletion failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Assign permissions to a role.
     *
     * @OA\Post(
     *     path="/api/v1/roles/{uuid}/permissions",
     *     operationId="rolesAssignPermissions",
     *     tags={"Roles"},
     *     summary="Assign permissions to a role",
     *     description="Set the role's permissions to exactly the given set of permission uuids (Spatie syncPermissions). The change takes effect immediately (the permission cache is cleared).<br><br>🔒 <b>Required permission:</b> <code>roles-assign-permissions</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "roles-assign-permissions"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The role uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"permission_uuids"},
     *
     *             @OA\Property(property="permission_uuids", type="array", minItems=1, description="The complete set of permission uuids for the role", @OA\Items(type="string", format="uuid", example="9b76e738-13ef-4b1e-8a44-4d25f5c33f02"))
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Permissions assigned successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Permissions assigned successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", example={})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing roles-assign-permissions permission"),
     *     @OA\Response(response=404, description="No role or permission exists for a provided uuid"),
     *     @OA\Response(response=422, description="Validation failure (unknown role or permission uuid)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function assignPermissions(AssignPermissionsRequest $request, string $uuid): JsonResponse
    {
        try {
            $this->RoleService->assignPermissions($uuid, $request->validated('permission_uuids'));

            return $this->apiResponse('Permissions assigned successfully.', 200, []);
        } catch (ValidationException $e) {
            throw $e;
        } catch (ModelNotFoundException) {
            return $this->apiResponse('The requested resource was not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Permission assignment failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Remove permissions from a role.
     *
     * @OA\Delete(
     *     path="/api/v1/roles/{uuid}/permissions",
     *     operationId="rolesRemovePermissions",
     *     tags={"Roles"},
     *     summary="Remove permissions from a role",
     *     description="Revoke the given permissions from the role. Removing permissions from the Admin role is rejected — the Admin role must retain all available permissions.<br><br>🔒 <b>Required permission:</b> <code>roles-remove-permissions</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "roles-remove-permissions"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The role uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"permission_uuids"},
     *
     *             @OA\Property(property="permission_uuids", type="array", minItems=1, description="The permission uuids to revoke", @OA\Items(type="string", format="uuid", example="9b76e738-13ef-4b1e-8a44-4d25f5c33f02"))
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Permissions removed successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Permissions removed successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", example={})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing roles-remove-permissions permission"),
     *     @OA\Response(response=404, description="No role or permission exists for a provided uuid"),
     *     @OA\Response(response=422, description="Validation failure (unknown uuids, or the Admin role must retain all available permissions)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function removePermissions(RemovePermissionsRequest $request, string $uuid): JsonResponse
    {
        try {
            $this->RoleService->removePermissions($uuid, $request->validated('permission_uuids'));

            return $this->apiResponse('Permissions removed successfully.', 200, []);
        } catch (ValidationException $e) {
            throw $e;
        } catch (ModelNotFoundException) {
            return $this->apiResponse('The requested resource was not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Permission removal failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Assign the role to users.
     *
     * @OA\Post(
     *     path="/api/v1/roles/{uuid}/users",
     *     operationId="rolesAssignUsers",
     *     tags={"Roles"},
     *     summary="Assign the role to users",
     *     description="Assign this role to every user whose uuid is provided. Assigning a role the user already has is idempotent. The change takes effect immediately.<br><br>🔒 <b>Required permission:</b> <code>roles-assign-users</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "roles-assign-users"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The role uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"user_uuids"},
     *
     *             @OA\Property(property="user_uuids", type="array", minItems=1, description="The uuids of the users to assign the role to", @OA\Items(type="string", format="uuid", example="6f5a2b7c-1e93-4e57-9dcb-7a0c4d5e2f01"))
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Role assigned successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Role assigned successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", example={})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing roles-assign-users permission"),
     *     @OA\Response(response=404, description="No role or user exists for a provided uuid"),
     *     @OA\Response(response=422, description="Validation failure (unknown role or user uuid)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function assignToUsers(AssignRoleUsersRequest $request, string $uuid): JsonResponse
    {
        try {
            $this->RoleService->assignToUsers($uuid, $request->validated('user_uuids'));

            return $this->apiResponse('Role assigned successfully.', 200, []);
        } catch (ValidationException $e) {
            throw $e;
        } catch (ModelNotFoundException) {
            return $this->apiResponse('The requested resource was not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Role assignment failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }

    /**
     * Remove the role from users.
     *
     * @OA\Delete(
     *     path="/api/v1/roles/{uuid}/users",
     *     operationId="rolesRemoveUsers",
     *     tags={"Roles"},
     *     summary="Remove the role from users",
     *     description="Remove this role from every user whose uuid is provided. The change takes effect immediately.<br><br>🔒 <b>Required permission:</b> <code>roles-remove-users</code>",
     *     security={{"bearerAuth": {}}},
     *     x={"required-permission": "roles-remove-users"},
     *
     *     @OA\Parameter(name="uuid", in="path", required=true, description="The role uuid", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"user_uuids"},
     *
     *             @OA\Property(property="user_uuids", type="array", minItems=1, description="The uuids of the users to remove the role from", @OA\Items(type="string", format="uuid", example="6f5a2b7c-1e93-4e57-9dcb-7a0c4d5e2f01"))
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Role removed successfully",
     *
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Role removed successfully."),
     *             @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(property="data", type="object", example={})
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Missing roles-remove-users permission"),
     *     @OA\Response(response=404, description="No role or user exists for a provided uuid"),
     *     @OA\Response(response=422, description="Validation failure (unknown role or user uuid)"),
     *     @OA\Response(response=500, description="Server error")
     * )
     */
    public function removeFromUsers(RemoveRoleUsersRequest $request, string $uuid): JsonResponse
    {
        try {
            $this->RoleService->removeFromUsers($uuid, $request->validated('user_uuids'));

            return $this->apiResponse('Role removed successfully.', 200, []);
        } catch (ValidationException $e) {
            throw $e;
        } catch (ModelNotFoundException) {
            return $this->apiResponse('The requested resource was not found.', 404, []);
        } catch (\Throwable $e) {
            Log::error('Role removal from users failed: '.$e->getMessage());

            return $this->apiResponse('An unexpected error occurred.', 500, []);
        }
    }
}
