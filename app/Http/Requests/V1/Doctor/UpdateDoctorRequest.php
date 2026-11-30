<?php

namespace App\Http\Requests\V1\Doctor;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDoctorRequest extends FormRequest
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
     * Same rules as StoreDoctorRequest, but every field is optional: only
     * the fields present in the payload are validated and updated. When
     * `clinic_uuids` is present the service syncs the doctor_clinic pivot
     * inside its update transaction; when it is absent the current clinic
     * associations are kept unchanged.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'specialty' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'clinic_uuids' => ['sometimes', 'required', 'array', 'min:1'],
            'clinic_uuids.*' => ['required', 'string', 'exists:clinics,uuid'],
        ];
    }
}
