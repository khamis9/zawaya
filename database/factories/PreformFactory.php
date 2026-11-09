<?php

namespace Database\Factories;

use App\Actions\Preforms\TakePreformNumber;
use App\Enums\PreformStatus;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Preform>
 */
class PreformFactory extends Factory
{
    /**
     * Define the model's default state: an active preform for $1,000, nothing paid.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fn (): int => TakePreformNumber::handle(),
            'customer_id' => Customer::factory(),
            'seller_id' => User::factory(),
            'status' => PreformStatus::Active,
            'order_date' => '2026-11-01',
            'delivery_date' => '2026-12-01',
            'notes' => null,
            'subtotal' => '1000.00',
            'discount_type' => null,
            'discount_value' => null,
            'discount_amount' => '0.00',
            'total' => '1000.00',
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => ['status' => PreformStatus::Pending]);
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => ['status' => PreformStatus::Archived]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PreformStatus::Cancelled,
            'cancel_reason' => 'Customer changed their mind',
            'cancelled_at' => now(),
        ]);
    }
}
