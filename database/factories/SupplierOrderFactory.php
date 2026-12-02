<?php

namespace Database\Factories;

use App\Enums\SupplierOrderStatus;
use App\Enums\WarehouseState;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierOrder>
 */
class SupplierOrderFactory extends Factory
{
    /**
     * Define the model's default state: an order waiting for the goods. The
     * total is left at 0; give it lines through SaveSupplierOrder, or set it.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'customer_id' => null,
            'preform_id' => null,
            'ordered_on' => '2026-11-01',
            'expected_on' => '2026-11-15',
            'voucher_number' => null,
            'notes' => null,
            'total' => '0.00',
            'status' => SupplierOrderStatus::Ordered,
        ];
    }

    public function received(string $on = '2026-11-08'): static
    {
        return $this->state(fn (array $attributes) => ['status' => SupplierOrderStatus::Received, 'received_on' => $on, 'warehouse_state' => WarehouseState::Arrived]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupplierOrderStatus::Cancelled,
            'cancelled_at' => now(),
            'cancel_reason' => 'No longer needed',
        ]);
    }
}
