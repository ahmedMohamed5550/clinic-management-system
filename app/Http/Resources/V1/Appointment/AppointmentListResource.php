<?php

namespace App\Http\Resources\V1\Appointment;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * List Resource for the Appointments module: the compact shape used by the
 * paginated list endpoint. Public identifiers are UUIDs — the internal
 * database id is never exposed.
 */
class AppointmentListResource extends JsonResource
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
            'patient_name' => $this->patient_name,
            'patient_phone' => $this->patient_phone,
            'scheduled_at' => $this->scheduled_at?->toISOString(),
            'status' => $this->status?->value,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
