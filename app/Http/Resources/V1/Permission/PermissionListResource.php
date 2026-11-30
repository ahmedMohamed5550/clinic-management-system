<?php

namespace App\Http\Resources\V1\Permission;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * List Resource of the available permissions (Role and Permission Management
 * module).
 *
 * @mixin \App\Models\V1\Permission
 */
class PermissionListResource extends JsonResource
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
        ];
    }
}
