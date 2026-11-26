<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Daily housekeeping: notifications that were read and are older than 90 days
 * leave the bell's table. Unread ones stay, however old.
 */
#[Signature('notifications:prune')]
#[Description('Delete read notifications older than 90 days')]
class PruneNotifications extends Command
{
    public const int KEEP_DAYS = 90;

    public function handle(): int
    {
        $deleted = DatabaseNotification::query()
            ->whereNotNull('read_at')
            ->where('created_at', '<', now()->subDays(self::KEEP_DAYS))
            ->delete();

        $this->components->info('Read notifications deleted: '.(int) $deleted.'.');

        return self::SUCCESS;
    }
}
