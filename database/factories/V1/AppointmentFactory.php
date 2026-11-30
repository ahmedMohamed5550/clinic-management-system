<?php

namespace Database\Factories\V1;

use App\Enums\AppointmentStatus;
use App\Models\V1\Appointment;
use App\Models\V1\Clinic;
use App\Models\V1\Doctor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Factory for the V1 Appointment model.
 *
 * Project models live in App\Models\V1, so project factories MUST live in
 * database/factories/V1 with the Database\Factories\V1 namespace — Laravel's
 * HasFactory convention resolves App\Models\V1\{Model} to
 * Database\Factories\V1\{Model}Factory.
 *
 * Never set `uuid` here: the Model's `creating` hook generates it.
 */
class AppointmentFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<\App\Models\V1\Appointment>
     */
    protected $model = Appointment::class;

    /**
     * Define the model's default state.
     *
     * The business rule requires every appointment's doctor to be
     * associated with the appointment's clinic through the doctor_clinic
     * pivot, so the default state creates a doctor and a clinic that are
     * attached to each other before returning the appointment attributes.
     * Passing explicit `doctor_id` / `clinic_id` values to make() or
     * create() overrides the pair only when the caller guarantees the pair
     * is itself associated through the pivot.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $clinic = Clinic::factory()->create();
        $doctor = Doctor::factory()->create();
        $doctor->clinics()->attach($clinic);

        return [
            'doctor_id' => $doctor->id,
            'clinic_id' => $clinic->id,
            'patient_name' => fake()->name(),
            'patient_phone' => fake()->phoneNumber(),
            'patient_notes' => fake()->sentence(),
            'scheduled_at' => fake()->dateTimeBetween('+1 day', '+30 days'),
            'status' => AppointmentStatus::SCHEDULED->value,
        ];
    }
}
