<?php

use App\Enums\NotificationType;
use App\Enums\WeeklyPlanSection;

/**
 * Read a `const NAME = [...] as const` string list from a file in resources/js/lib.
 *
 * @return list<string>
 */
function frontendConstant(string $file, string $constant): array
{
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/lib/'.$file);

    preg_match('/export const '.$constant.' = \[(.*?)\] as const;/s', $source, $match);
    preg_match_all("/'([a-z_.]+)'/", $match[1] ?? '', $values);

    return $values[1];
}

test('the frontend knows exactly the weekly plan sections, in order', function () {
    expect(frontendConstant('weekly-plan.ts', 'WEEKLY_PLAN_SECTIONS'))->toBe(WeeklyPlanSection::values());
});

test('the frontend knows exactly the notification types', function () {
    $types = array_map(fn (NotificationType $type): string => $type->value, NotificationType::cases());

    expect(frontendConstant('notifications.ts', 'NOTIFICATION_TYPES'))->toBe($types);
});
