<?php

namespace App\Console\Commands;

use App\Support\DeliverySchedule;
use App\Support\Notifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Every morning (08:00, Asia/Beirut): active preforms whose delivery date has
 * passed, to the people who can reschedule them. Silent when there are none.
 */
#[Signature('notifications:deliveries-overdue')]
#[Description('Notify the users who edit the delivery schedule of overdue deliveries, if there are any')]
class RemindOverdueDeliveries extends Command
{
    public function handle(): int
    {
        $count = DeliverySchedule::overdue()['count'];

        if ($count > 0) {
            Notifier::deliveriesOverdue($count);
        }

        $this->components->info("Overdue deliveries: {$count}.");

        return self::SUCCESS;
    }
}
