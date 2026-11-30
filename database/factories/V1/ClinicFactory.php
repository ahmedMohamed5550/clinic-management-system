<?php

namespace Database\Factories\V1;

use App\Models\V1\Clinic;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Factory for the V1 Clinic model.
 *
 * Project models live in App\Models\V1, so project factories MUST live in
 * database/factories/V1 with the Database\Factories\V1 namespace — Laravel's
 * HasFactory convention resolves App\Models\V1\{Model} to
 * Database\Factories\V1\{Model}Factory.
 *
 * Never set `uuid` here: the Model's `creating` hook generates it.
 */
class ClinicFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<\App\Models\V1\Clinic>
     */
    protected $model = Clinic::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Clinic',
            'address' => fake()->address(),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->unique()->safeEmail(),
        ];
    }
}
