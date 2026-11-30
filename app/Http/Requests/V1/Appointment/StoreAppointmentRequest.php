<?php

namespace App\Http\Requests\V1\Appointment;

use App\Enums\AppointmentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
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
     * `doctor_uuid` and `clinic_uuid` are the public identifiers; the
     * service resolves them into the internal doctor_id/clinic_id foreign
     * keys and verifies the doctor is associated with the clinic through
     * the doctor_clinic pivot (422 on violation). `status` accepts the
     * App\Enums\AppointmentStatus values and defaults to `scheduled` when
     * absent.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'doctor_uuid' => ['required', 'string', 'exists:doctors,uuid'],
            'clinic_uuid' => ['required', 'string', 'exists:clinics,uuid'],
            'patient_name' => ['required', 'string', 'max:255'],
            'patient_phone' => ['nullable', 'string', 'max:255'],
            'patient_notes' => ['nullable', 'string', 'max:255'],
            'scheduled_at' => ['required', 'date'],
            'status' => ['nullable', Rule::enum(AppointmentStatus::class)],
        ];
    }
}
