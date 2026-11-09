<?php

namespace Database\Factories;

use App\Enums\ProductionOrderType;
use App\Models\Preform;
use App\Models\ProductionOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductionOrder>
 */
class ProductionOrderFactory extends Factory
{
    /**
     * Define the model's default state: a generic draft.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'preform_id' => Preform::factory(),
            'type' => ProductionOrderType::Generic,
            'model_name' => ucfirst(fake()->word()).' table',
            'color' => 'Walnut',
            'details' => null,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn (array $attributes) => ['sent_at' => now()->subDay()]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => ['cancelled_at' => now()]);
    }
}
