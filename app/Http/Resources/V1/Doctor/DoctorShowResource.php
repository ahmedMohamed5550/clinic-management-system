<?php

namespace App\Http\Resources\V1\Doctor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show Resource for the Doctors module: the full shape used by the show
 * (and create/update) endpoints, including the doctor's associated clinics
 * as a compact array (uuid, name).
 */
class DoctorShowResource extends JsonResource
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
            'clinics' => $this->whenLoaded('clinics', function () {
                return $this->clinics->map(fn ($clinic) => [
                    'uuid' => $clinic->uuid,
                    'name' => $clinic->name,
                ])->values()->all();
            }),
        ];
    }
}
