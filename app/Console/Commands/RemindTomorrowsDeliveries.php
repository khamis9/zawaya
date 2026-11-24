<?php

namespace App\Console\Commands;

use App\Support\DeliverySchedule;
use App\Support\Notifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Every evening (18:00, Asia/Beirut): how many deliveries are planned for
 * tomorrow, to everyone who sees the schedule. Nothing is sent on a day off.
 */
#[Signature('notifications:deliveries-tomorrow')]
#[Description("Notify the delivery schedule's users of tomorrow's deliveries, if there are any")]
class RemindTomorrowsDeliveries extends Command
{
    public function handle(): int
    {
        $tomorrow = today()->addDay()->toDateString();
        $count = DeliverySchedule::onDay($tomorrow)->count();

        if ($count > 0) {
            Notifier::deliveriesTomorrow($count, $tomorrow);
        }

        $this->components->info("Deliveries tomorrow: {$count}.");

        return self::SUCCESS;
    }
}
