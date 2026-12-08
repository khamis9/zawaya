<?php

namespace Database\Factories;

use App\Models\CashBoxClosing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashBoxClosing>
 */
class CashBoxClosingFactory extends Factory
{
    /**
     * Define the model's default state: a day counted with no difference.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'closing_date' => '2026-11-05',
            'counted_cash' => '100.00',
            'expected_cash' => '100.00',
            'difference' => '0.00',
            'whish_balance' => '0.00',
        ];
    }
}
