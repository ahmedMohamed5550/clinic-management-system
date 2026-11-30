<?php

namespace App\Http\Requests\V1\Doctor;

use Illuminate\Foundation\Http\FormRequest;

class StoreDoctorRequest extends FormRequest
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
     * `clinic_uuids` carries the public clinic identifiers the doctor must
     * be associated with; the service resolves them into internal ids and
     * syncs the doctor_clinic pivot inside its create transaction.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'specialty' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'clinic_uuids' => ['required', 'array', 'min:1'],
            'clinic_uuids.*' => ['required', 'string', 'exists:clinics,uuid'],
        ];
    }
}
