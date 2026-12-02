<?php

namespace App\Support;

use App\Enums\PermissionName;
use App\Enums\PreformStatus;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\SupplierOrder;
use App\Models\User;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * The one definition of a preform's warehouse progress, in SQL and PHP.
 *
 * A preform's orders are its sent, not cancelled production orders and its
 * not cancelled supplier orders. An order is complete once it is no longer
 * waiting: arrived in the warehouse, delivered, or delivered directly. A
 * preform is *ready for delivery* when it has at least one order and all of
 * them are complete, *partly arrived* when some are, and *waiting* when none
 * are. Lists read the SQL (`Preform::scopeWithWarehouseProgress`), a single
 * preform reads `progress()`; both give the same answer.
 */
class WarehouseStates
{
    public const string READY = 'ready';

    public const string PARTLY = 'partly';

    public const string WAITING = 'waiting';

    private const string PRODUCTION = 'production_orders.preform_id = preforms.id and production_orders.sent_at is not null and production_orders.cancelled_at is null and production_orders.deleted_at is null';

    private const string SUPPLIER = "supplier_orders.preform_id = preforms.id and supplier_orders.status <> 'cancelled' and supplier_orders.deleted_at is null";

    /** SQL: how many orders the preform (the outer `preforms` row) has. */
    public const string TOTAL = '((select count(*) from production_orders where '.self::PRODUCTION.') + (select count(*) from supplier_orders where '.self::SUPPLIER.'))';

    /** SQL: how many of them are arrived, delivered or delivered directly. */
    public const string COMPLETE = '((select count(*) from production_orders where '.self::PRODUCTION." and production_orders.warehouse_state <> 'waiting') + (select count(*) from supplier_orders where ".self::SUPPLIER." and supplier_orders.warehouse_state <> 'waiting'))";

    /** SQL condition: at least one order of the preform is in the warehouse now. */
    public const string HAS_ARRIVED = '(exists (select 1 from production_orders where '.self::PRODUCTION." and production_orders.warehouse_state = 'arrived') or exists (select 1 from supplier_orders where ".self::SUPPLIER." and supplier_orders.warehouse_state = 'arrived'))";

    /**
     * The progress of one preform: `state` is ready, partly or waiting, and
     * null when the preform has no order yet or is no longer waiting for its
     * delivery (delivered, cancelled or deleted).
     *
     * @return array{state: string|null, complete: int, total: int}
     */
    public static function progress(Preform $preform): array
    {
        if ($preform->trashed() || ! in_array($preform->status, [PreformStatus::Active, PreformStatus::Pending], true)) {
            return ['state' => null, 'complete' => 0, 'total' => 0];
        }

        if ($preform->getAttribute('warehouse_total') !== null) {
            $total = (int) $preform->getAttribute('warehouse_total');
            $complete = (int) $preform->getAttribute('warehouse_complete');
        } else {
            $row = DB::table('preforms')
                ->where('preforms.id', $preform->id)
                ->select([new Expression(self::TOTAL.' as total'), new Expression(self::COMPLETE.' as complete')])
                ->first();
            $total = (int) ($row->total ?? 0);
            $complete = (int) ($row->complete ?? 0);
        }

        return [
            'state' => match (true) {
                $total === 0 => null,
                $complete === $total => self::READY,
                $complete > 0 => self::PARTLY,
                default => self::WAITING,
            },
            'complete' => $complete,
            'total' => $total,
        ];
    }

    /**
     * Who may press the warehouse buttons: production orders need
     * `warehouse.update` (the permission that received goods before);
     * supplier orders also by whoever may receive them (`supplier_orders.update`).
     * The factory view never touches a supplier order.
     */
    public static function canChange(User $user, ProductionOrder|SupplierOrder $order): bool
    {
        if ($order instanceof SupplierOrder) {
            return ! $user->seesFactoryViewOnly()
                && $user->canAny([PermissionName::WarehouseUpdate->value, PermissionName::SupplierOrdersUpdate->value]);
        }

        return $user->can(PermissionName::WarehouseUpdate->value);
    }
}
