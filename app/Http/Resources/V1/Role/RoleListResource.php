<?php

namespace App\Http\Resources\V1\Role;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * List Resource of the Role and Permission Management module (compact fields
 * only; references/api-standards.md, API Resources).
 *
 * @mixin \App\Models\V1\Role
 */
class RoleListResource extends JsonResource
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
