<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\SupplierItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierItem>
 */
class SupplierItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'name' => fake()->words(3, true),
            'category' => 'tables',
            'description' => null,
            'buy_price' => '100.00',
            'wholesale_price' => '140.00',
            'retail_price' => '170.00',
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => ['archived_at' => now()]);
    }
}
