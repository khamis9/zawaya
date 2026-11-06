<?php

namespace Database\Factories;

use App\Enums\ProductCategory;
use App\Models\Area;
use App\Models\Supplier;
use Database\Factories\Concerns\GeneratesLebanesePhones;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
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
            'name' => fake()->company(),
            'contact_person' => fake()->name(),
            'phone' => $this->lebaneseMobile(),
            'phone_secondary' => null,
            'area_id' => Area::factory(),
            'address' => fake()->streetAddress(),
            'categories' => fake()->randomElements(
                array_filter(ProductCategory::cases(), fn (ProductCategory $category) => $category !== ProductCategory::Other),
                fake()->numberBetween(1, 3),
            ),
            'categories_note' => null,
            'notes' => null,
            'is_active' => true,
        ];
    }

    /**
     * A supplier that is no longer used.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * A supplier of the given categories.
     *
     * @param  list<ProductCategory>  $categories
     */
    public function supplying(array $categories): static
    {
        return $this->state(fn (array $attributes) => [
            'categories' => $categories,
        ]);
    }
}
