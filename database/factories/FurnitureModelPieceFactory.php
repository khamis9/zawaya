<?php

namespace Database\Factories;

use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FurnitureModelPiece>
 */
class FurnitureModelPieceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $retail = fake()->numberBetween(15, 250) * 10;

        return [
            'furniture_model_id' => FurnitureModel::factory(),
            'name' => ucfirst(fake()->word()),
            'size_type' => null,
            'retail_price' => number_format($retail, 2, '.', ''),
            'wholesale_price' => number_format($retail * 0.85, 2, '.', ''),
            'cost_price' => number_format($retail * 0.55, 2, '.', ''),
            'sort_order' => 0,
        ];
    }
}
