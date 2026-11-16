<?php

namespace Database\Factories;

use App\Enums\MaintenanceStatus;
use App\Models\Customer;
use App\Models\MaintenanceRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceRequest>
 */
class MaintenanceRequestFactory extends Factory
{
    /**
     * Define the model's default state: an open request.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'preform_id' => null,
            'requested_on' => now()->subDays(fake()->numberBetween(1, 30))->toDateString(),
            'visit_on' => null,
            'details' => fake()->randomElement(['Loose leg on the sofa', 'Drawer rail is stuck', 'Fabric torn near the seam', 'Wardrobe door does not close']),
            'handled_by' => null,
            'status' => MaintenanceStatus::Open,
        ];
    }

    public function scheduled(string $visitOn = '2026-11-14'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => MaintenanceStatus::Scheduled,
            'visit_on' => $visitOn,
        ]);
    }

    public function done(string $on = '2026-11-08'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => MaintenanceStatus::Done,
            'visit_on' => $on,
            'completed_on' => $on,
            'resolution_note' => 'Fixed on site',
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => MaintenanceStatus::Cancelled,
            'cancel_reason' => 'Customer no longer needs it',
        ]);
    }
}
