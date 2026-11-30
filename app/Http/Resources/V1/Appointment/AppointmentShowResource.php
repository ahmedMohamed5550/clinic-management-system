<?php

namespace App\Http\Resources\V1\Appointment;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show Resource for the Appointments module: the full shape used by the
 * show (and create/update) endpoints, including the appointment's doctor
 * (uuid, name, specialty) and clinic (uuid, name) as compact objects.
 */
class AppointmentShowResource extends JsonResource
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
            'patient_notes' => $this->patient_notes,
            'scheduled_at' => $this->scheduled_at?->toISOString(),
            'status' => $this->status?->value,
            'created_at' => $this->created_at?->toISOString(),
            'doctor' => $this->whenLoaded('doctor', function () {
                return [
                    'uuid' => $this->doctor->uuid,
                    'name' => $this->doctor->name,
                    'specialty' => $this->doctor->specialty,
                ];
            }),
            'clinic' => $this->whenLoaded('clinic', function () {
                return [
                    'uuid' => $this->clinic->uuid,
                    'name' => $this->clinic->name,
                ];
            }),
        ];
    }
}
