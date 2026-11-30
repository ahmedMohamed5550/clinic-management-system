<?php

namespace App\Http\Resources\V1\Role;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show Resource of the Role and Permission Management module: the role with
 * the permissions currently assigned to it.
 *
 * @mixin \App\Models\V1\Role
 *
 * @OA\Schema(
 *     schema="RoleShow",
 *     type="object",
 *
 *     @OA\Property(property="uuid", type="string", format="uuid"),
 *     @OA\Property(property="name", type="string", example="Admin"),
 *     @OA\Property(
 *         property="permissions",
 *         type="array",
 *         description="The permissions currently assigned to the role (empty when not loaded)",
 *
 *         @OA\Items(
 *             type="object",
 *
 *             @OA\Property(property="uuid", type="string", format="uuid"),
 *             @OA\Property(property="name", type="string", example="roles-list")
 *         )
 *     ),
 *     @OA\Property(property="created_at", type="string", format="date-time", nullable=true),
 *     @OA\Property(property="updated_at", type="string", format="date-time", nullable=true)
 * )
 */
class RoleShowResource extends JsonResource
{
    /**
     * Transform the resource into a JSON array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'permissions' => $this->whenLoaded('permissions', function () {
                return $this->permissions
                    ->map(fn ($permission) => [
                        'uuid' => $permission->uuid,
                        'name' => $permission->name,
                    ])
                    ->values();
            }),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
