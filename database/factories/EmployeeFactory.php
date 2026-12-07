<?php

namespace Database\Factories;

use App\Enums\MaritalStatus;
use App\Models\Employee;
use Database\Factories\Concerns\GeneratesLebanesePhones;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    use GeneratesLebanesePhones;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'father_name' => fake()->firstNameMale(),
            'mother_name' => fake()->firstNameFemale(),
            'phone' => $this->lebaneseMobile(),
            'phone_secondary' => null,
            'address' => fake()->streetAddress(),
            'marital_status' => fake()->randomElement(MaritalStatus::cases()),
            'salary' => fake()->numberBetween(400, 1500).'.00',
            'previous_workplace' => null,
            'notes' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
