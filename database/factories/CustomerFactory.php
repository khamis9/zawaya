<?php

namespace Database\Factories;

use App\Enums\CustomerType;
use App\Models\Area;
use App\Models\Customer;
use Database\Factories\Concerns\GeneratesLebanesePhones;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    use GeneratesLebanesePhones;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => $this->lebaneseMobile(),
            'phone_secondary' => null,
            'area_id' => Area::factory(),
            'address' => fake()->streetAddress(),
            'floor' => (string) fake()->numberBetween(0, 12),
            'type' => CustomerType::Retail,
            'company_name' => null,
            'notes' => null,
        ];
    }

    /**
     * A retail customer (buys for their own home).
     */
    public function retail(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => CustomerType::Retail,
            'company_name' => null,
        ]);
    }

    /**
     * A wholesale customer (جملة): buys in quantity, usually a business.
     */
    public function wholesale(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => CustomerType::Wholesale,
            'company_name' => fake()->company(),
        ]);
    }

    /**
     * A customer with a second phone number.
     */
    public function withSecondaryPhone(): static
    {
        return $this->state(fn (array $attributes) => [
            'phone_secondary' => $this->lebaneseMobile(),
        ]);
    }
}
