<?php

namespace App\Support;

use App\Enums\PermissionName;
use App\Enums\WeeklyPlanSection;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Support\Arr;

/**
 * The only way a weekly plan leaves the server (page, print, PDF): the snapshot
 * cut down to what this viewer may see.
 *
 * - A section appears only with its permission (`WeeklyPlanSection::permission()`).
 * - The factory's view gets sent orders only and no review flag, as on its own screens.
 * - The amount to collect on a delivery needs `preforms.view` outside the factory's view.
 * - Money: what we owe suppliers also needs `supplier_orders.view`.
 */
final class WeeklyPlanView
{
    /**
     * @param  list<WeeklyPlanSection>|null  $only  Limit to these sections (printing one section).
     * @return array{week_start: string, week_end: string, generated_at: string, sections: array<string, array<string, mixed>>}
     */
    public static function for(WeeklyPlan $plan, User $viewer, ?array $only = null): array
    {
        $data = $plan->data;
        $sections = [];

        foreach (WeeklyPlanSection::visibleTo($viewer) as $section) {
            if ($only !== null && ! in_array($section, $only, true)) {
                continue;
            }

            /** @var array<string, mixed> $content */
            $content = $data[$section->value] ?? [];

            $sections[$section->value] = match ($section) {
                WeeklyPlanSection::Factory => self::factory($content, $viewer),
                WeeklyPlanSection::Deliveries => self::deliveries($content, $viewer),
                WeeklyPlanSection::Money => self::money($content, $viewer),
                WeeklyPlanSection::Warehouse => self::warehouse($content, $viewer),
                default => $content,
            };
        }

        return [
            'week_start' => $plan->week_start->toDateString(),
            'week_end' => $plan->week_start->addDays(6)->toDateString(),
            'generated_at' => $plan->generated_at->toIso8601String(),
            'sections' => $sections,
        ];
    }

    /**
     * The factory has no preform pages, so its view carries no preform ids.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private static function warehouse(array $content, User $viewer): array
    {
        if (! $viewer->seesFactoryViewOnly()) {
            return $content;
        }

        /** @var list<array<string, mixed>> $orders */
        $orders = $content['orders'] ?? [];

        // Supplier orders are never the factory's business.
        $orders = array_values(array_filter($orders, fn (array $order): bool => ($order['kind'] ?? 'production') !== 'supplier'));

        return [...$content, 'orders' => array_map(fn (array $order): array => Arr::except($order, ['preform_id']), $orders)];
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private static function factory(array $content, User $viewer): array
    {
        if (! $viewer->seesFactoryViewOnly()) {
            return $content;
        }

        $forFactory = fn (array $orders): array => array_values(array_map(
            function (array $order): array {
                unset($order['needs_review'], $order['preform_id']);

                return $order;
            },
            array_filter($orders, fn (array $order): bool => $order['sent'] === true),
        ));

        /** @var list<array{date: string, orders: list<array<string, mixed>>}> $days */
        $days = $content['days'] ?? [];
        /** @var list<array<string, mixed>> $overdue */
        $overdue = $content['overdue'] ?? [];

        return [
            'days' => array_map(fn (array $day): array => ['date' => $day['date'], 'orders' => $forFactory($day['orders'])], $days),
            'overdue' => $forFactory($overdue),
        ];
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private static function deliveries(array $content, User $viewer): array
    {
        if (self::seesAmounts($viewer)) {
            return $content;
        }

        /** @var list<array{date: string, deliveries: list<array<string, mixed>>}> $days */
        $days = $content['days'] ?? [];

        $content['days'] = array_map(fn (array $day): array => [
            'date' => $day['date'],
            'deliveries' => array_map(function (array $delivery): array {
                unset($delivery['remaining']);

                return $delivery;
            }, $day['deliveries']),
        ], $days);

        return $content;
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private static function money(array $content, User $viewer): array
    {
        if (! $viewer->can(PermissionName::SupplierOrdersView->value)) {
            unset($content['owed_to_suppliers']);
        }

        return $content;
    }

    public static function seesAmounts(User $viewer): bool
    {
        return $viewer->can(PermissionName::PreformsView->value) && ! $viewer->seesFactoryViewOnly();
    }
}
