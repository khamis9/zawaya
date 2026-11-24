<?php

namespace App\Enums;

use App\Models\User;

/**
 * Every kind of notification. The bell shows them all; a user can mute any of
 * them for push in Settings › Notifications (`users.notification_preferences`).
 *
 * Texts are `notifications.text.<value>` (or a variant key), rendered in the
 * reader's language from stored parameters; they never contain prices.
 */
enum NotificationType: string
{
    case ProductionOrderSent = 'production_order_sent';
    case ProductionOrderUpdated = 'production_order_updated';
    case ProductionOrderCancelled = 'production_order_cancelled';
    case DeliveriesTomorrow = 'deliveries_tomorrow';
    case DeliveriesOverdue = 'deliveries_overdue';
    case SupplierGoodsArrived = 'supplier_goods_arrived';
    case MaintenanceRequested = 'maintenance_requested';
    case PreformCancelled = 'preform_cancelled';
    case WeeklyPlanReady = 'weekly_plan_ready';
    case Test = 'test';

    public function textKey(): string
    {
        return 'notifications.text.'.$this->value;
    }

    /**
     * Whether this user could ever receive this type, so whether its push
     * switch is worth showing. Mirrors the recipients in `Notifier`.
     */
    public function relevantTo(User $user): bool
    {
        return match ($this) {
            self::ProductionOrderSent,
            self::ProductionOrderUpdated,
            self::ProductionOrderCancelled => $user->can(PermissionName::ProductionOrdersView->value) && $user->seesFactoryViewOnly(),
            self::DeliveriesTomorrow => $user->can(PermissionName::DeliveriesView->value),
            self::DeliveriesOverdue => $user->can(PermissionName::DeliveriesUpdate->value),
            self::SupplierGoodsArrived,
            self::PreformCancelled => $user->can(PermissionName::PreformsView->value) && ! $user->seesFactoryViewOnly(),
            self::MaintenanceRequested => $user->can(PermissionName::MaintenanceUpdate->value),
            self::WeeklyPlanReady => WeeklyPlanSection::visibleTo($user) !== [],
            self::Test => false,
        };
    }

    /**
     * The types a user can switch on or off, in a stable order.
     *
     * @return list<self>
     */
    public static function configurableFor(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $type): bool => $type->relevantTo($user)));
    }
}
