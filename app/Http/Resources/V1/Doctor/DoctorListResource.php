<?php

namespace App\Http\Resources\V1\Doctor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * List Resource for the Doctors module: the compact shape used by the
 * paginated list endpoint. Public identifiers are UUIDs — the internal
 * database id is never exposed.
 */
class DoctorListResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'specialty' => $this->specialty,
            'phone' => $this->phone,
            'email' => $this->email,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
