<?php

namespace Database\Factories\V1;

use App\Models\V1\Doctor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Factory for the V1 Doctor model.
 *
 * Project models live in App\Models\V1, so project factories MUST live in
 * database/factories/V1 with the Database\Factories\V1 namespace — Laravel's
 * HasFactory convention resolves App\Models\V1\{Model} to
 * Database\Factories\V1\{Model}Factory.
 *
 * Never set `uuid` here: the Model's `creating` hook generates it.
 */
class DoctorFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<\App\Models\V1\Doctor>
     */
    protected $model = Doctor::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Dr. '.fake()->name(),
            'specialty' => fake()->randomElement([
                'Cardiology',
                'Dermatology',
                'Neurology',
                'Orthopedics',
                'Pediatrics',
                'General Medicine',
            ]),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->unique()->safeEmail(),
        ];
    }
}
