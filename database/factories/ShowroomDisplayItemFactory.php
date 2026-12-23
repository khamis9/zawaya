<?php

namespace Database\Factories;

use App\Enums\DisplayStatus;
use App\Enums\SaleUnit;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\ShowroomDisplayItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShowroomDisplayItem>
 */
class ShowroomDisplayItemFactory extends Factory
{
    /**
     * Define the model's default state: a full set on display.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'furniture_model_id' => FurnitureModel::factory(),
            'sale_unit' => SaleUnit::Set,
            'quantity' => 1,
            'color' => fake()->randomElement(['Beige', 'Walnut', 'Off-white', 'Charcoal grey', 'Olive green']),
            'price' => number_format(fake()->numberBetween(120, 600) * 10, 2, '.', ''),
            // Fixed and early: tests sell or move items on fixed dates in late 2026.
            'displayed_on' => fake()->dateTimeBetween('2026-01-01', '2026-06-30')->format('Y-m-d'),
            'status' => DisplayStatus::OnDisplay,
            'status_changed_on' => null,
            'notes' => null,
        ];
    }

    public function sold(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DisplayStatus::Sold,
            'status_changed_on' => now()->subDays(2)->toDateString(),
            'sold_customer_id' => Customer::factory(),
        ]);
    }

    public function removed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DisplayStatus::Removed,
            'status_changed_on' => now()->subDays(5)->toDateString(),
        ]);
    }
}
