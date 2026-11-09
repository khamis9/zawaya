<?php

namespace Database\Factories;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\Preform;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state: a $100 cash instalment.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'preform_id' => Preform::factory(),
            'customer_id' => fn (array $attributes): int => Preform::query()->whereKey($attributes['preform_id'])->firstOrFail()->customer_id,
            'kind' => PaymentKind::Installment,
            'amount' => '100.00',
            'method' => PaymentMethod::Cash,
            'paid_on' => '2026-11-01',
            'received_by' => null,
            'note' => null,
        ];
    }

    public function first(): static
    {
        return $this->state(fn (array $attributes) => ['kind' => PaymentKind::FirstPayment]);
    }
}
