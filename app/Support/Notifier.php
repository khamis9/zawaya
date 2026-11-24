<?php

namespace App\Support;

use App\Enums\NotificationType;
use App\Enums\PermissionName;
use App\Models\MaintenanceRequest;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Notifications\AppNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * The one place that decides who hears about what. Actions and controllers
 * call it with the actor's id, who is always left out.
 *
 * Production orders go to the factory's view only, with no prices; the other
 * events go to the people whose permission covers them. Notifications are
 * queued and sent after the surrounding transaction commits.
 */
final class Notifier
{
    /**
     * Orders sent to the factory: one notification, however many orders.
     *
     * @param  Collection<int, ProductionOrder>  $orders
     */
    public static function productionOrdersSent(Preform $preform, Collection $orders, ?int $actorId): void
    {
        if ($orders->isEmpty()) {
            return;
        }

        self::send(NotificationRecipients::factoryViewers($actorId), $orders->count() === 1
            ? self::aboutOrder(NotificationType::ProductionOrderSent, $orders->first())
            : new AppNotification(
                NotificationType::ProductionOrderSent,
                ['count' => $orders->count(), ...self::preformParams($preform)],
                self::ordersUrl($preform),
                'notifications.text.production_order_sent_many',
            ));
    }

    public static function productionOrderUpdated(ProductionOrder $order, ?int $actorId): void
    {
        self::send(NotificationRecipients::factoryViewers($actorId), self::aboutOrder(NotificationType::ProductionOrderUpdated, $order));
    }

    /**
     * Sent orders that were cancelled (drafts never reached the factory).
     *
     * @param  Collection<int, ProductionOrder>  $orders
     */
    public static function productionOrdersCancelled(Preform $preform, Collection $orders, ?int $actorId): void
    {
        $orders = $orders->filter(fn (ProductionOrder $order): bool => $order->sent_at !== null)->values();

        if ($orders->isEmpty()) {
            return;
        }

        self::send(NotificationRecipients::factoryViewers($actorId), $orders->count() === 1
            ? self::aboutOrder(NotificationType::ProductionOrderCancelled, $orders->first())
            : new AppNotification(
                NotificationType::ProductionOrderCancelled,
                ['count' => $orders->count(), ...self::preformParams($preform)],
                self::ordersUrl($preform),
                'notifications.text.production_order_cancelled_many',
            ));
    }

    public static function preformCancelled(Preform $preform, ?int $actorId): void
    {
        self::send(
            NotificationRecipients::showroomViewers(PermissionName::PreformsView, $actorId),
            new AppNotification(NotificationType::PreformCancelled, self::preformParams($preform), route('preforms.show', $preform, false)),
        );
    }

    /**
     * Goods ordered from a supplier for a preform arrived.
     */
    public static function supplierGoodsArrived(SupplierOrder $order, ?int $actorId): void
    {
        $preform = $order->preform;

        if ($preform === null) {
            return;
        }

        self::send(
            NotificationRecipients::showroomViewers(PermissionName::PreformsView, $actorId),
            new AppNotification(
                NotificationType::SupplierGoodsArrived,
                [...self::preformParams($preform), 'supplier' => $order->supplier->name],
                route('preforms.show', $preform, false),
            ),
        );
    }

    public static function maintenanceRequested(MaintenanceRequest $request, ?int $actorId): void
    {
        self::send(
            NotificationRecipients::withPermission(PermissionName::MaintenanceUpdate, $actorId),
            new AppNotification(
                NotificationType::MaintenanceRequested,
                ['customer' => $request->customer->name],
                route('maintenance.show', $request, false),
            ),
        );
    }

    public static function deliveriesTomorrow(int $count, string $date): void
    {
        self::send(
            NotificationRecipients::withPermission(PermissionName::DeliveriesView),
            new AppNotification(
                NotificationType::DeliveriesTomorrow,
                ['count' => $count],
                route('deliveries.index', ['date' => $date], false),
            ),
        );
    }

    public static function deliveriesOverdue(int $count): void
    {
        self::send(
            NotificationRecipients::withPermission(PermissionName::DeliveriesUpdate),
            new AppNotification(NotificationType::DeliveriesOverdue, ['count' => $count], route('deliveries.index', [], false)),
        );
    }

    public static function weeklyPlanReady(WeeklyPlan $plan, ?int $actorId): void
    {
        self::send(
            NotificationRecipients::weeklyPlanReaders($actorId),
            new AppNotification(
                NotificationType::WeeklyPlanReady,
                [
                    'from' => $plan->week_start->format('d/m/Y'),
                    'to' => $plan->week_start->addDays(6)->format('d/m/Y'),
                ],
                route('weekly-plan.index', ['week' => $plan->week_start->toDateString()], false),
            ),
        );
    }

    /**
     * The "Send a test" button: to this user only, push included.
     */
    public static function test(User $user): void
    {
        $user->notify(new AppNotification(NotificationType::Test, [], route('notifications.index', [], false)));
    }

    private static function aboutOrder(NotificationType $type, ProductionOrder $order): AppNotification
    {
        /** @var Preform $preform */
        $preform = $order->preform;

        return new AppNotification(
            $type,
            [
                'type' => 'production_orders.types.'.$order->type->value,
                'model' => (string) $order->model_name,
                ...self::preformParams($preform),
            ],
            route('production-orders.show', $order, false),
            translate: ['type'],
        );
    }

    /**
     * @return array{number: int, customer: string}
     */
    private static function preformParams(Preform $preform): array
    {
        return ['number' => $preform->number, 'customer' => $preform->customer->name];
    }

    private static function ordersUrl(Preform $preform): string
    {
        return route('production-orders.index', ['search' => (string) $preform->number], false);
    }

    /**
     * @param  iterable<User>  $users
     */
    private static function send(iterable $users, AppNotification $notification): void
    {
        $users = collect($users);

        if ($users->isNotEmpty()) {
            Notification::send($users, $notification);
        }
    }
}
