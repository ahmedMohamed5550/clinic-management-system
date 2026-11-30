<?php

namespace App\Http\Resources\V1\Clinic;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show Resource for the Clinics module: the full shape used by the show
 * (and create/update) endpoints, including the clinic's associated doctors
 * as a compact array (uuid, name, specialty).
 */
class ClinicShowResource extends JsonResource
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
            'address' => $this->address,
            'phone' => $this->phone,
            'email' => $this->email,
            'created_at' => $this->created_at?->toISOString(),
            'doctors' => $this->whenLoaded('doctors', function () {
                return $this->doctors->map(fn ($doctor) => [
                    'uuid' => $doctor->uuid,
                    'name' => $doctor->name,
                    'specialty' => $doctor->specialty,
                ])->values()->all();
            }),
        ];
    }
}
