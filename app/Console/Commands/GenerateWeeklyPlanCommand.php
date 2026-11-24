<?php

namespace App\Console\Commands;

use App\Actions\WeeklyPlans\GenerateWeeklyPlan;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

/**
 * Scheduled every Sunday at 22:00 (Asia/Beirut) for the week starting the next
 * day. `--week` takes any date (dd/mm/yyyy or yyyy-mm-dd) and plans its week.
 */
#[Signature('weekly-plan:generate {--week= : A date in the week to plan (default: the week starting next Monday)}')]
#[Description('Generate (or regenerate) the weekly plan snapshot')]
class GenerateWeeklyPlanCommand extends Command
{
    public function handle(): int
    {
        $week = $this->option('week');

        try {
            $date = is_string($week) && $week !== ''
                ? self::parse($week)
                : CarbonImmutable::today()->next(CarbonImmutable::MONDAY);
        } catch (Throwable) {
            $this->components->error('The --week option must be a date, such as 2026-11-30 or 30/11/2026.');

            return self::INVALID;
        }

        $plan = GenerateWeeklyPlan::handle($date);

        $this->components->info('Weekly plan generated for the week of '.$plan->week_start->format('d/m/Y').'.');

        return self::SUCCESS;
    }

    private static function parse(string $value): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat(str_contains($value, '/') ? '!d/m/Y' : '!Y-m-d', $value);

        if (! $date instanceof CarbonImmutable) {
            throw new InvalidArgumentException($value);
        }

        return $date;
    }
}
