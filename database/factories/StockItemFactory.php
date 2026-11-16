<?php

namespace Database\Factories;

use App\Enums\StockStatus;
use App\Models\StockItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockItem>
 */
class StockItemFactory extends Factory
{
    /**
     * Define the model's default state: a free-text item in stock.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'furniture_model_id' => null,
            'name' => fake()->randomElement(['Corner sofa', 'Oak dining table', 'Velvet armchair', 'Bedroom set', 'Coffee table']),
            'quantity' => fake()->numberBetween(1, 4),
            'contents' => null,
            'color' => fake()->randomElement(['Beige', 'Walnut', 'Off-white', 'Charcoal grey']),
            'stocked_on' => now()->subDays(fake()->numberBetween(1, 60))->toDateString(),
            'location' => null,
            'notes' => null,
            'status' => StockStatus::InStock,
        ];
    }

    public function sold(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StockStatus::Sold,
            'status_changed_on' => now()->subDays(2)->toDateString(),
        ]);
    }

    public function removed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StockStatus::Removed,
            'status_changed_on' => now()->subDays(3)->toDateString(),
        ]);
    }
}
