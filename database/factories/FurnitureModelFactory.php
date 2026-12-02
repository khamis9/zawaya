<?php

namespace Database\Factories;

use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FurnitureModel>
 */
class FurnitureModelFactory extends Factory
{
    /**
     * Define the model's default state: a bedroom set sold as a full set only.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $retail = fake()->numberBetween(120, 600) * 10;

        return [
            'name' => ucfirst(fake()->unique()->word()).' '.fake()->randomElement(['Classic', 'Modern', 'Royal', 'Nordic', 'Cedar']),
            'category' => 'bedrooms',
            'description' => null,
            'set_retail_price' => number_format($retail, 2, '.', ''),
            'set_wholesale_price' => number_format($retail * 0.85, 2, '.', ''),
            'set_cost_price' => number_format($retail * 0.55, 2, '.', ''),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    /**
     * A living-room model with the original five sizes as pieces (and a set price).
     */
    public function livingRoom(): static
    {
        return $this->state(fn (array $attributes) => ['category' => 'living_rooms'])
            ->afterCreating(function (FurnitureModel $model): void {
                foreach (['large', 'medium', 'small', 'pouf', 'chaise_longue'] as $order => $size) {
                    FurnitureModelPiece::factory()->for($model)->create([
                        'name' => ucfirst(str_replace('_', ' ', $size)),
                        'size_type' => $size,
                        'sort_order' => $order,
                    ]);
                }
            });
    }

    /**
     * Pieces only: no full-set price.
     *
     * @param  list<string>  $names
     */
    public function piecesOnly(array $names = ['Table', 'Chair']): static
    {
        return $this->state(fn (array $attributes) => [
            'set_retail_price' => null,
            'set_wholesale_price' => null,
            'set_cost_price' => null,
        ])->withPieces($names);
    }

    /**
     * Add pieces with prices (on top of whatever set price the model has).
     *
     * @param  list<string>  $names
     */
    public function withPieces(array $names = ['Bed', 'Wardrobe', 'Nightstand']): static
    {
        return $this->afterCreating(function (FurnitureModel $model) use ($names): void {
            foreach ($names as $order => $name) {
                FurnitureModelPiece::factory()->for($model)->create(['name' => $name, 'sort_order' => $order]);
            }
        });
    }
}
