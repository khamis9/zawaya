<?php

namespace Database\Factories;

use App\Enums\CashBoxEntryType;
use App\Enums\PaymentMethod;
use App\Models\CashBoxEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashBoxEntry>
 */
class CashBoxEntryFactory extends Factory
{
    /**
     * Define the model's default state: a $100 cash deposit.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => CashBoxEntryType::Deposit,
            'direction' => 'in',
            'method' => PaymentMethod::Cash,
            'amount' => '100.00',
            'entry_date' => '2026-11-05',
        ];
    }
}
