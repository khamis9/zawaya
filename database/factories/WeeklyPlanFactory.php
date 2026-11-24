<?php

namespace Database\Factories;

use App\Models\WeeklyPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeeklyPlan>
 */
class WeeklyPlanFactory extends Factory
{
    /**
     * Define the model's default state: an empty plan for the week of 30/11/2026.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'week_start' => '2026-11-30',
            'generated_at' => '2026-11-29 22:00:00',
            'generated_by' => null,
            'data' => [
                'week_start' => '2026-11-30',
                'week_end' => '2026-12-06',
                'factory' => ['days' => [], 'overdue' => []],
                'deliveries' => ['days' => [], 'overdue_count' => 0],
                'suppliers' => ['expected' => [], 'overdue' => []],
                'maintenance' => ['scheduled' => [], 'unscheduled' => []],
                'warehouse' => ['orders' => []],
                'money' => ['to_collect' => '0.00', 'stale_customers' => [], 'owed_to_suppliers' => '0.00'],
            ],
        ];
    }
}
