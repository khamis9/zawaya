<?php

namespace Database\Factories;

use App\Enums\SupplierPaymentMethod;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierPayment>
 */
class SupplierPaymentFactory extends Factory
{
    /**
     * Define the model's default state: $100 in cash.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'amount' => '100.00',
            'method' => SupplierPaymentMethod::Cash,
            'method_note' => null,
            'paid_on' => '2026-11-05',
            'note' => null,
            'is_advance' => false,
            'paid_by' => null,
        ];
    }

    public function voided(): static
    {
        return $this->state(fn (array $attributes) => ['voided_at' => now(), 'void_reason' => 'Entered twice']);
    }
}
