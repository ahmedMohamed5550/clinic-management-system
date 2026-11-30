<?php

namespace App\Http\Requests\V1\Appointment;

use App\Enums\AppointmentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAppointmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Same rules as StoreAppointmentRequest, but every field is optional:
     * only the fields present in the payload are validated and updated.
     * When `doctor_uuid` or `clinic_uuid` is present, the service
     * re-validates the doctor/clinic association using the effective pair
     * (the provided value or the record's current other side) — 422 on
     * violation.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'doctor_uuid' => ['sometimes', 'required', 'string', 'exists:doctors,uuid'],
            'clinic_uuid' => ['sometimes', 'required', 'string', 'exists:clinics,uuid'],
            'patient_name' => ['sometimes', 'required', 'string', 'max:255'],
            'patient_phone' => ['sometimes', 'nullable', 'string', 'max:255'],
            'patient_notes' => ['sometimes', 'nullable', 'string', 'max:255'],
            'scheduled_at' => ['sometimes', 'required', 'date'],
            'status' => ['sometimes', 'nullable', Rule::enum(AppointmentStatus::class)],
        ];
    }
}
